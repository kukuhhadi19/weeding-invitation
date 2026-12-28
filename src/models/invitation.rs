use laravel::auth::{Access, policy};
use laravel::db;
use laravel::model::{BelongsTo, Faker, HasMany, Hooks, IntoCreate, create, factory, model};
use laravel::storage;
use laravel::time::Timestamp;
use serde::{Deserialize, Serialize};

use crate::models::{Event, GalleryPhoto, LoveStory, Template, User, Wish};

#[derive(Clone, Debug, PartialEq, Eq, Serialize, Deserialize)]
pub struct GiftAccount {
    #[serde(rename = "type")]
    pub account_type: String,
    pub provider: String,
    pub account_number: String,
    pub account_name: String,
}

#[derive(Clone, Debug, PartialEq, Eq, Serialize, Deserialize)]
pub struct QuestGreetingLine {
    pub start_ms: u32,
    pub end_ms: u32,
    pub text: String,
}

#[model(hooks)]
pub struct Invitation {
    pub id: i64,
    pub user_id: i64,
    pub template_id: i64,
    pub slug: String,
    #[default]
    pub status: String,
    pub groom_name: String,
    pub groom_nickname: Option<String>,
    pub groom_parents: Option<String>,
    pub bride_name: String,
    pub bride_nickname: Option<String>,
    pub bride_parents: Option<String>,
    pub couple_story_intro: Option<String>,
    pub gift_info: Option<db::Json<Vec<GiftAccount>>>,
    #[default]
    pub music_enabled: bool,
    pub music_url: Option<String>,
    pub quest_greeting_audio_path: Option<String>,
    pub quest_greeting_script: Option<db::Json<Vec<QuestGreetingLine>>>,
    #[default]
    pub wishes_auto_approve: bool,
    #[default]
    pub is_private: bool,
    pub access_code_hash: Option<String>,
    pub private_message: Option<String>,
    pub last_autosaved_at: Option<Timestamp>,
    pub published_at: Option<Timestamp>,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub user: BelongsTo<User>,
    #[belongs_to]
    pub template: BelongsTo<Template>,
    #[has_many]
    pub events: HasMany<Event>,
    #[has_many]
    pub love_stories: HasMany<LoveStory>,
    #[has_many]
    pub gallery_photos: HasMany<GalleryPhoto>,
    #[has_many]
    pub wishes: HasMany<Wish>,
}

impl Invitation {
    pub const STATUS_DRAFT: &str = "draft";
    pub const STATUS_PUBLISHED: &str = "published";
    pub const STATUS_ARCHIVED: &str = "archived";

    pub fn is_published(&self) -> bool {
        self.status == Self::STATUS_PUBLISHED
    }

    pub fn is_draft(&self) -> bool {
        self.status == Self::STATUS_DRAFT
    }

    pub fn is_archived(&self) -> bool {
        self.status == Self::STATUS_ARCHIVED
    }
}

impl Hooks for Invitation {
    async fn deleting(&self) -> laravel::Result<()> {
        let photos = GalleryPhoto::query()
            .filter(GalleryPhoto::invitation_id.eq(self.id))
            .get()
            .await?;
        let wishes = Wish::query().filter(Wish::invitation_id.eq(self.id)).get().await?;

        if let Ok(disk) = storage::disk("public") {
            for photo in photos {
                let _ = disk.delete(&photo.photo_path).await;
            }
            for w in wishes {
                if let Some(ref vn_path) = w.voice_note_path {
                    let _ = disk.delete(vn_path).await;
                }
            }
            if let Some(ref greeting_path) = self.quest_greeting_audio_path {
                let _ = disk.delete(greeting_path).await;
            }
        }

        Ok(())
    }
}

pub struct InvitationPolicy;

#[policy]
impl InvitationPolicy {
    pub fn view(user: &User, invitation: &Invitation) -> Access {
        if user.id == invitation.user_id {
            Access::allow()
        } else {
            Access::deny_as_not_found()
        }
    }

    pub fn update(user: &User, invitation: &Invitation) -> Access {
        if user.id == invitation.user_id {
            Access::allow()
        } else {
            Access::deny_as_not_found()
        }
    }

    pub fn delete(user: &User, invitation: &Invitation) -> Access {
        if user.id == invitation.user_id {
            Access::allow()
        } else {
            Access::deny_as_not_found()
        }
    }
}

#[factory(Invitation)]
pub struct InvitationFactory;

impl InvitationFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<Invitation> {
        let slug = format!("undangan-{}", fake.number(100_000..999_999));

        create!(Invitation {
            user: User::factory(),
            template: Template::factory(),
            slug,
            status: Invitation::STATUS_DRAFT,
            groom_name: fake.name(),
            bride_name: fake.name(),
            music_enabled: false,
            wishes_auto_approve: true,
        })
    }

    pub fn published(self) -> Self {
        self.state(|inv, _| inv.status(Invitation::STATUS_PUBLISHED).published_at(laravel::now()))
    }
}
