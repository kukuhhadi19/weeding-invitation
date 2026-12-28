use laravel::auth::Authorizable;
use laravel::http::UploadedFile;
use laravel::prelude::*;
use laravel::validation::InvalidInput;
use laravel::view::View;
use serde::Serialize;
use serde_json::json;

use crate::models::{
    Category, Event, GalleryPhoto, GiftAccount, Invitation, InvitationPolicy, QuestGreetingLine, Template, User,
};
use crate::services::{gallery, invitation as invitation_service, privacy, quest, subscription, theme_config, wish};

#[derive(Serialize)]
struct InvitationListItem {
    id: i64,
    slug: String,
    status: String,
    groom_name: String,
    bride_name: String,
    template_name: String,
    template_slug: String,
    category_name: String,
    is_premium: bool,
    events_count: usize,
    gallery_count: usize,
    wishes_count: usize,
    pending_wishes_count: usize,
    public_url: String,
    updated_label: String,
    published_label: Option<String>,
}

#[derive(Serialize)]
struct SelectableTemplateCard {
    id: i64,
    name: String,
    slug: String,
    category_name: String,
    is_premium: bool,
    is_locked: bool,
    primary_color: String,
    secondary_color: String,
    accent_color: String,
    thumbnail_url: Option<String>,
}

#[derive(Serialize)]
struct GalleryPhotoView {
    id: i64,
    url: String,
    caption: Option<String>,
    sort_order: i32,
}

#[laravel::query]
pub struct CreateInvitationQuery {
    #[default]
    template: String,
}

#[laravel::query]
pub struct EditInvitationQuery {
    #[default = "couple".to_owned()]
    tab: String,
}

#[laravel::input]
#[validate(authenticated)]
pub struct StoreInvitationForm {
    #[validate(required, exists(Template::id))]
    template_id: i64,
    #[serde(default)]
    groom_name: Option<String>,
    #[serde(default)]
    groom_nickname: Option<String>,
    #[serde(default)]
    groom_parents: Option<String>,
    #[serde(default)]
    bride_name: Option<String>,
    #[serde(default)]
    bride_nickname: Option<String>,
    #[serde(default)]
    bride_parents: Option<String>,
    #[serde(default)]
    couple_story_intro: Option<String>,
    #[serde(default)]
    slug: Option<String>,
}

#[laravel::input]
#[validate(authenticated)]
pub struct CoupleUpdateForm {
    #[serde(default)]
    groom_name: Option<String>,
    #[serde(default)]
    groom_nickname: Option<String>,
    #[serde(default)]
    groom_parents: Option<String>,
    #[serde(default)]
    bride_name: Option<String>,
    #[serde(default)]
    bride_nickname: Option<String>,
    #[serde(default)]
    bride_parents: Option<String>,
    #[serde(default)]
    couple_story_intro: Option<String>,
    #[serde(default)]
    slug: Option<String>,
    #[serde(default)]
    music_enabled: bool,
    #[serde(default)]
    music_url: Option<String>,
}

#[laravel::input]
pub struct EventRowInput {
    #[serde(default)]
    pub is_active: bool,
    #[serde(default)]
    pub title: Option<String>,
    #[serde(default)]
    pub event_date: Option<String>,
    #[serde(default)]
    pub start_time: Option<String>,
    #[serde(default)]
    pub end_time: Option<String>,
    #[serde(default)]
    pub venue_name: Option<String>,
    #[serde(default)]
    pub venue_address: Option<String>,
    #[serde(default)]
    pub maps_embed_url: Option<String>,
}

impl From<EventRowInput> for invitation_service::EventFormRow {
    fn from(r: EventRowInput) -> Self {
        Self {
            is_active: r.is_active,
            title: r.title.unwrap_or_default(),
            event_date: r.event_date.unwrap_or_default(),
            start_time: r.start_time.unwrap_or_default(),
            end_time: r.end_time.unwrap_or_default(),
            venue_name: r.venue_name.unwrap_or_default(),
            venue_address: r.venue_address.unwrap_or_default(),
            maps_embed_url: r.maps_embed_url.unwrap_or_default(),
        }
    }
}

#[laravel::input]
#[validate(authenticated)]
pub struct DualEventsJsonInput {
    pub akad: EventRowInput,
    pub resepsi: EventRowInput,
}

#[laravel::input]
pub struct LoveStoryRowInput {
    #[serde(default)]
    pub title: Option<String>,
    #[serde(default)]
    pub story_date: Option<String>,
    #[serde(default)]
    pub description: Option<String>,
    #[serde(default)]
    pub sort_order: i32,
}

#[laravel::input]
#[validate(authenticated)]
pub struct LoveStoriesJsonInput {
    #[serde(default)]
    pub entries: Vec<LoveStoryRowInput>,
}

#[laravel::input]
pub struct GiftAccountInput {
    #[serde(default, rename = "type")]
    pub account_type: Option<String>,
    #[serde(default)]
    pub provider: Option<String>,
    #[serde(default)]
    pub account_number: Option<String>,
    #[serde(default)]
    pub account_name: Option<String>,
}

#[laravel::input]
#[validate(authenticated)]
pub struct GiftAccountsJsonInput {
    #[serde(default)]
    pub accounts: Vec<GiftAccountInput>,
}

#[laravel::input]
#[validate(authenticated)]
pub struct GalleryUploadForm {
    #[validate(required)]
    photos: Vec<UploadedFile>,
}

#[laravel::input]
#[validate(authenticated)]
pub struct ReorderGalleryInput {
    #[serde(default)]
    pub ordered_ids: Vec<i64>,
}

#[laravel::input]
#[validate(authenticated)]
pub struct UpdateCaptionInput {
    #[serde(default)]
    caption: Option<String>,
}

#[laravel::input]
#[validate(authenticated)]
pub struct WishesModeInput {
    #[serde(default)]
    auto_approve: Option<bool>,
}

#[laravel::input]
#[validate(authenticated)]
pub struct WishVisibilityInput {
    #[serde(default)]
    is_visible: Option<bool>,
}

#[laravel::input]
#[validate(authenticated)]
pub struct QuestGreetingUploadForm {
    #[validate(required)]
    audio: UploadedFile,
}

#[laravel::input]
pub struct QuestGreetingLineInput {
    #[serde(default)]
    pub start_ms: u32,
    #[serde(default)]
    pub end_ms: u32,
    #[serde(default)]
    pub text: String,
}

#[laravel::input]
#[validate(authenticated)]
pub struct QuestGreetingScriptInput {
    #[serde(default)]
    pub lines: Vec<QuestGreetingLineInput>,
}

pub async fn index(user: Authenticated<User>) -> laravel::Result<View> {
    let quota = subscription::get_quota_summary(&user, None).await?;
    let invitations_db = Invitation::query()
        .filter(Invitation::user_id.eq(user.id))
        .order_by(Invitation::updated_at.desc())
        .get()
        .await?;

    let templates = Template::all().await?;
    let categories = Category::all().await?;

    let mut items = Vec::with_capacity(invitations_db.len());
    for inv in invitations_db {
        let tpl = templates.iter().find(|t| t.id == inv.template_id);
        let category_name = tpl
            .and_then(|t| categories.iter().find(|c| c.id == t.category_id))
            .map_or_else(|| "Koleksi".to_owned(), |c| c.name.clone());

        let events_count = Event::query()
            .filter(Event::invitation_id.eq(inv.id) & Event::is_active.eq(true))
            .count()
            .await?;

        let gallery_count = GalleryPhoto::query()
            .filter(GalleryPhoto::invitation_id.eq(inv.id))
            .count()
            .await?;

        let (wishes_count, pending_wishes_count) = wish::invitation_wish_counts(inv.id).await?;

        items.push(InvitationListItem {
            id: inv.id,
            slug: inv.slug.clone(),
            status: inv.status.clone(),
            groom_name: inv.groom_name,
            bride_name: inv.bride_name,
            template_name: tpl.map_or_else(|| "Template".to_owned(), |t| t.name.clone()),
            template_slug: tpl.map_or_else(String::new, |t| t.slug.clone()),
            category_name,
            is_premium: tpl.is_some_and(|t| t.is_premium),
            events_count: events_count as usize,
            gallery_count: gallery_count as usize,
            wishes_count,
            pending_wishes_count,
            public_url: invitation_service::public_url_for(&inv.slug, None),
            updated_label: invitation_service::format_timestamp_for_ui(inv.updated_at),
            published_label: inv.published_at.map(invitation_service::format_timestamp_for_ui),
        });
    }

    Ok(view(
        "invitations.index",
        data! {
            invitations => items,
            quota,
        },
    ))
}

pub async fn create(user: Authenticated<User>, Query(query): Query<CreateInvitationQuery>) -> laravel::Result<View> {
    let quota = subscription::get_quota_summary(&user, None).await?;
    let can_use_premium = subscription::can_use_template(&user, true).await?;
    let can_custom_slug = subscription::can_use_custom_slug(&user).await?;

    let active_categories = Category::query().filter(Category::is_active.eq(true)).get().await?;

    let active_templates = Template::query()
        .filter(Template::is_active.eq(true))
        .order_by(Template::is_premium)
        .order_by(Template::id)
        .get()
        .await?;

    let selectable_templates: Vec<SelectableTemplateCard> = active_templates
        .into_iter()
        .filter(|tpl| active_categories.iter().any(|c| c.id == tpl.category_id))
        .map(|tpl| {
            let category_name = active_categories
                .iter()
                .find(|c| c.id == tpl.category_id)
                .map_or_else(|| "Koleksi".to_owned(), |c| c.name.clone());
            let is_locked = tpl.is_premium && !can_use_premium;
            let thumbnail_url = theme_config::public_thumbnail_url(tpl.thumbnail_path.as_deref());

            SelectableTemplateCard {
                id: tpl.id,
                name: tpl.name,
                slug: tpl.slug,
                category_name,
                is_premium: tpl.is_premium,
                is_locked,
                primary_color: tpl.theme_config.primary_color,
                secondary_color: tpl.theme_config.secondary_color,
                accent_color: tpl.theme_config.accent_color,
                thumbnail_url,
            }
        })
        .collect();

    let requested = query.template.trim();
    let selected_template_id = if !requested.is_empty() {
        selectable_templates
            .iter()
            .find(|t| !t.is_locked && (t.slug == requested || t.id.to_string() == requested))
            .map(|t| t.id)
    } else {
        None
    }
    .or_else(|| selectable_templates.iter().find(|t| !t.is_locked).map(|t| t.id));

    Ok(view(
        "invitations.create",
        data! {
            templates => selectable_templates,
            selected_template_id,
            quota,
            can_use_premium,
            can_custom_slug,
        },
    ))
}

pub async fn store(user: Authenticated<User>, Valid(form): Valid<StoreInvitationForm>) -> laravel::Result<Redirect> {
    let template = Template::find_or_fail(form.template_id).await?;

    let input = invitation_service::CoupleDraftInput {
        groom_name: form.groom_name.unwrap_or_default(),
        groom_nickname: opt_ref(form.groom_nickname.as_deref()),
        groom_parents: opt_ref(form.groom_parents.as_deref()),
        bride_name: form.bride_name.unwrap_or_default(),
        bride_nickname: opt_ref(form.bride_nickname.as_deref()),
        bride_parents: opt_ref(form.bride_parents.as_deref()),
        couple_story_intro: opt_ref(form.couple_story_intro.as_deref()),
        slug: opt_ref(form.slug.as_deref()),
        music_enabled: None,
        music_url: None,
    };

    let created = invitation_service::create_draft(&user, &template, &input).await?;

    Ok(
        Redirect::to(format!("/invitations/{}/edit?tab=events", created.id)).with(
            "status",
            "Draft undangan berhasil dibuat! Silakan lanjutkan melengkapi jadwal acara.",
        ),
    )
}

pub async fn edit(
    user: Authenticated<User>,
    Params(id): Params<i64>,
    Query(query): Query<EditInvitationQuery>,
) -> laravel::Result<View> {
    let invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::view, &invitation).await?;

    let template = Template::find_or_fail(invitation.template_id).await?;
    let theme_cfg = theme_config::resolve_for_render(&template.theme_config);
    let quota = subscription::get_quota_summary(&user, None).await?;
    let can_custom_slug = subscription::can_use_custom_slug(&user).await?;

    let events_state = invitation_service::editor_events_state(&invitation).await?;
    let love_stories = invitation_service::love_story_editor_state(&invitation).await?;
    let gift_accounts = invitation_service::gift_editor_state(&invitation);
    let gallery_quota = gallery::quota_summary(&user, &invitation).await?;
    let photos_db = invitation_service::load_ordered_gallery_photos(invitation.id).await?;

    let mut gallery_photos = Vec::with_capacity(photos_db.len());
    for p in photos_db {
        gallery_photos.push(GalleryPhotoView {
            id: p.id,
            url: gallery::public_photo_url(&p.photo_path).await,
            caption: p.caption,
            sort_order: p.sort_order,
        });
    }

    let hints = invitation_service::completeness_hints(&invitation).await?;
    let public_url = invitation_service::public_url_for(&invitation.slug, None);
    let last_autosaved_label = invitation
        .last_autosaved_at
        .map(invitation_service::format_timestamp_for_ui);

    let active_tab = match query.tab.as_str() {
        "events" | "story" | "gift" | "gallery" | "wishes" | "publish" => query.tab,
        _ => "couple".to_owned(),
    };

    let wishes_moderation = wish::moderation_state(&invitation).await?;
    let music_presets: Vec<(&str, &str)> = invitation_service::MUSIC_PRESETS.to_vec();
    let is_quest_template = template.blade_path == "invitation-templates.kampung-bahagia-quest";
    let quest_greeting_audio_url = quest::public_audio_url(invitation.quest_greeting_audio_path.as_deref()).await;
    let quest_greeting_script: Vec<QuestGreetingLine> = invitation
        .quest_greeting_script
        .as_ref()
        .map(|j| j.0.clone())
        .unwrap_or_default();

    Ok(view(
        "invitations.edit",
        data! {
            invitation,
            template,
            theme_config => theme_cfg,
            quota,
            can_custom_slug,
            events_state,
            love_stories,
            gift_accounts,
            gallery_photos,
            gallery_quota,
            wishes_moderation,
            hints,
            public_url,
            last_autosaved_label,
            active_tab,
            music_presets,
            is_quest_template,
            quest_greeting_audio_url,
            quest_greeting_script,
            bank_providers => invitation_service::BANK_PROVIDERS,
            ewallet_providers => invitation_service::EWALLET_PROVIDERS,
        },
    ))
}

pub async fn update_couple(
    user: Authenticated<User>,
    Params(id): Params<i64>,
    request: Request,
) -> laravel::Result<Response> {
    let expects_json = request.expects_json();
    let form: CoupleUpdateForm = request.parse()?;

    let mut invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::update, &invitation).await?;

    let input = invitation_service::CoupleDraftInput {
        groom_name: form.groom_name.unwrap_or_default(),
        groom_nickname: opt_ref(form.groom_nickname.as_deref()),
        groom_parents: opt_ref(form.groom_parents.as_deref()),
        bride_name: form.bride_name.unwrap_or_default(),
        bride_nickname: opt_ref(form.bride_nickname.as_deref()),
        bride_parents: opt_ref(form.bride_parents.as_deref()),
        couple_story_intro: opt_ref(form.couple_story_intro.as_deref()),
        slug: opt_ref(form.slug.as_deref()),
        music_enabled: Some(form.music_enabled),
        music_url: opt_ref(form.music_url.as_deref()),
    };

    let updated = invitation_service::update_draft(&mut invitation, &user, &input).await?;

    if expects_json {
        return Ok(Json(json!({
            "saved": true,
            "slug": updated.slug,
            "public_url": invitation_service::public_url_for(&updated.slug, None),
            "last_autosaved_label": updated.last_autosaved_at.map(invitation_service::format_timestamp_for_ui),
        }))
        .into_response());
    }

    Ok(Redirect::to(format!("/invitations/{id}/edit?tab=couple"))
        .with("status", "Informasi mempelai dan musik latar berhasil disimpan.")
        .into_response())
}

pub async fn sync_events(
    user: Authenticated<User>,
    Params(id): Params<i64>,
    request: Request,
) -> laravel::Result<Response> {
    let expects_json = request.expects_json();
    let payload: DualEventsJsonInput = request.json()?;

    let invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::update, &invitation).await?;

    let dual = invitation_service::DualEventsState {
        akad: payload.akad.into(),
        resepsi: payload.resepsi.into(),
    };

    let saved_events = invitation_service::sync_events(&invitation, &dual).await?;

    if expects_json {
        return Ok(Json(json!({
            "saved": true,
            "events_count": saved_events.iter().filter(|e| e.is_active).count(),
            "last_autosaved_label": invitation_service::format_timestamp_for_ui(laravel::now().timestamp()),
        }))
        .into_response());
    }

    Ok(Redirect::to(format!("/invitations/{id}/edit?tab=events"))
        .with("status", "Jadwal acara berhasil diperbarui.")
        .into_response())
}

pub async fn sync_love_stories(
    user: Authenticated<User>,
    Params(id): Params<i64>,
    request: Request,
) -> laravel::Result<Response> {
    let expects_json = request.expects_json();
    let payload: LoveStoriesJsonInput = request.json()?;

    let invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::update, &invitation).await?;

    let rows: Vec<invitation_service::LoveStoryFormRow> = payload
        .entries
        .into_iter()
        .map(|entry| invitation_service::LoveStoryFormRow {
            title: entry.title.unwrap_or_default(),
            story_date: entry.story_date.unwrap_or_default(),
            description: entry.description.unwrap_or_default(),
            sort_order: entry.sort_order,
        })
        .collect();
    let saved = invitation_service::sync_love_stories(&invitation, &rows).await?;

    if expects_json {
        return Ok(Json(json!({
            "saved": true,
            "count": saved.len(),
            "last_autosaved_label": invitation_service::format_timestamp_for_ui(laravel::now().timestamp()),
        }))
        .into_response());
    }

    Ok(Redirect::to(format!("/invitations/{id}/edit?tab=story"))
        .with("status", "Timeline Kisah Cinta berhasil disimpan.")
        .into_response())
}

pub async fn sync_gifts(
    user: Authenticated<User>,
    Params(id): Params<i64>,
    request: Request,
) -> laravel::Result<Response> {
    let expects_json = request.expects_json();
    let payload: GiftAccountsJsonInput = request.json()?;

    let mut invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::update, &invitation).await?;

    let accounts: Vec<GiftAccount> = payload
        .accounts
        .into_iter()
        .map(|item| GiftAccount {
            account_type: item.account_type.unwrap_or_default(),
            provider: item.provider.unwrap_or_default(),
            account_number: item.account_number.unwrap_or_default(),
            account_name: item.account_name.unwrap_or_default(),
        })
        .collect();
    let saved = invitation_service::sync_gift_accounts(&mut invitation, &accounts).await?;

    if expects_json {
        return Ok(Json(json!({
            "saved": true,
            "accounts": saved,
            "last_autosaved_label": invitation_service::format_timestamp_for_ui(laravel::now().timestamp()),
        }))
        .into_response());
    }

    Ok(Redirect::to(format!("/invitations/{id}/edit?tab=gift"))
        .with("status", "Daftar rekening amplop digital berhasil disimpan.")
        .into_response())
}

pub async fn upload_gallery(
    user: Authenticated<User>,
    Params(id): Params<i64>,
    request: Request,
) -> laravel::Result<Response> {
    let expects_json = request.expects_json();
    let form: GalleryUploadForm = request.validate().await?;

    let invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::update, &invitation).await?;

    let _created = gallery::upload_photos(&user, &invitation, form.photos).await?;
    let all_photos = invitation_service::load_ordered_gallery_photos(invitation.id).await?;
    let quota = gallery::quota_summary(&user, &invitation).await?;

    let mut photo_views = Vec::with_capacity(all_photos.len());
    for photo in all_photos {
        photo_views.push(GalleryPhotoView {
            id: photo.id,
            url: gallery::public_photo_url(&photo.photo_path).await,
            caption: photo.caption,
            sort_order: photo.sort_order,
        });
    }

    if expects_json {
        return Ok(Json(json!({
            "saved": true,
            "photos": photo_views,
            "quota": quota,
        }))
        .into_response());
    }

    Ok(Redirect::to(format!("/invitations/{id}/edit?tab=gallery"))
        .with("status", "Foto galeri berhasil diunggah dan dioptimasi ke format WebP.")
        .into_response())
}

pub async fn reorder_gallery(
    user: Authenticated<User>,
    Params(id): Params<i64>,
    request: Request,
) -> laravel::Result<Json<serde_json::Value>> {
    let payload: ReorderGalleryInput = request.json()?;
    let invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::update, &invitation).await?;

    let reordered = gallery::reorder_photos(&invitation, &payload.ordered_ids).await?;
    let mut photo_views = Vec::with_capacity(reordered.len());
    for photo in reordered {
        photo_views.push(GalleryPhotoView {
            id: photo.id,
            url: gallery::public_photo_url(&photo.photo_path).await,
            caption: photo.caption,
            sort_order: photo.sort_order,
        });
    }

    Ok(Json(json!({
        "saved": true,
        "photos": photo_views,
    })))
}

pub async fn update_gallery_caption(
    user: Authenticated<User>,
    Params((id, photo_id)): Params<(i64, i64)>,
    request: Request,
) -> laravel::Result<Response> {
    let expects_json = request.expects_json();
    let form: UpdateCaptionInput = request.parse()?;

    let invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::update, &invitation).await?;

    let mut photo = GalleryPhoto::find_or_fail(photo_id).await?;
    if photo.invitation_id != invitation.id {
        laravel::abort!(404);
    }

    let updated = gallery::update_caption(&mut photo, form.caption.as_deref()).await?;

    if expects_json {
        return Ok(Json(json!({
            "saved": true,
            "photo": {
                "id": updated.id,
                "caption": updated.caption,
            }
        }))
        .into_response());
    }

    Ok(Redirect::to(format!("/invitations/{id}/edit?tab=gallery"))
        .with("status", "Keterangan foto berhasil diperbarui.")
        .into_response())
}

pub async fn delete_gallery_photo(
    user: Authenticated<User>,
    Params((id, photo_id)): Params<(i64, i64)>,
    request: Request,
) -> laravel::Result<Response> {
    let expects_json = request.expects_json();

    let invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::update, &invitation).await?;

    let photo = GalleryPhoto::find_or_fail(photo_id).await?;
    if photo.invitation_id != invitation.id {
        laravel::abort!(404);
    }

    gallery::delete_photo(photo).await?;
    let quota = gallery::quota_summary(&user, &invitation).await?;

    if expects_json {
        return Ok(Json(json!({
            "saved": true,
            "quota": quota,
        }))
        .into_response());
    }

    Ok(Redirect::to(format!("/invitations/{id}/edit?tab=gallery"))
        .with("status", "Foto berhasil dihapus dari galeri.")
        .into_response())
}

pub async fn update_wishes_mode(
    user: Authenticated<User>,
    Params(id): Params<i64>,
    request: Request,
) -> laravel::Result<Response> {
    let expects_json = request.expects_json();
    let form: WishesModeInput = request.parse()?;

    let mut invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::update, &invitation).await?;

    let next_auto_approve = form.auto_approve.unwrap_or(!invitation.wishes_auto_approve);
    wish::update_moderation_mode(&mut invitation, next_auto_approve).await?;

    let state = wish::moderation_state(&invitation).await?;
    let msg = if next_auto_approve {
        "Mode moderasi diubah ke Auto-Approve (ucapan baru langsung tampil)."
    } else {
        "Mode moderasi diubah ke Moderasi Manual (ucapan baru menunggu persetujuan)."
    };

    if expects_json {
        return Ok(Json(json!({
            "saved": true,
            "message": msg,
            "state": state,
        }))
        .into_response());
    }

    Ok(Redirect::to(format!("/invitations/{id}/edit?tab=wishes"))
        .with("status", msg)
        .into_response())
}

pub async fn update_wish_visibility(
    user: Authenticated<User>,
    Params((id, wish_id)): Params<(i64, i64)>,
    request: Request,
) -> laravel::Result<Response> {
    let expects_json = request.expects_json();
    let form: WishVisibilityInput = request.parse()?;

    let invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::update, &invitation).await?;

    let target_wish = crate::models::Wish::find_or_fail(wish_id).await?;
    if target_wish.invitation_id != invitation.id {
        laravel::abort!(404);
    }

    let next_visible = form.is_visible.unwrap_or(!target_wish.is_visible);
    let updated = wish::set_wish_visibility(&invitation, wish_id, next_visible).await?;
    let state = wish::moderation_state(&invitation).await?;
    let msg = if updated.is_visible {
        "Ucapan tamu ditampilkan di halaman publik."
    } else {
        "Ucapan tamu berhasil disembunyikan."
    };

    if expects_json {
        return Ok(Json(json!({
            "saved": true,
            "message": msg,
            "wish": wish::to_moderation_item(&updated),
            "state": state,
        }))
        .into_response());
    }

    Ok(Redirect::to(format!("/invitations/{id}/edit?tab=wishes"))
        .with("status", msg)
        .into_response())
}

pub async fn delete_wish(
    user: Authenticated<User>,
    Params((id, wish_id)): Params<(i64, i64)>,
    request: Request,
) -> laravel::Result<Response> {
    let expects_json = request.expects_json();

    let invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::update, &invitation).await?;

    wish::delete_wish(&invitation, wish_id).await?;
    let state = wish::moderation_state(&invitation).await?;
    let msg = "Ucapan tamu berhasil dihapus permanen.";

    if expects_json {
        return Ok(Json(json!({
            "saved": true,
            "message": msg,
            "state": state,
        }))
        .into_response());
    }

    Ok(Redirect::to(format!("/invitations/{id}/edit?tab=wishes"))
        .with("status", msg)
        .into_response())
}

pub async fn publish(user: Authenticated<User>, Params(id): Params<i64>) -> laravel::Result<Redirect> {
    let mut invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::update, &invitation).await?;

    invitation_service::publish(&mut invitation, &user).await?;

    Ok(Redirect::to(format!("/invitations/{id}/edit?tab=publish")).with(
        "status",
        "Undangan berhasil dipublikasikan! Sekarang dapat diakses tamu melalui tautan publik.",
    ))
}

pub async fn unpublish(user: Authenticated<User>, Params(id): Params<i64>) -> laravel::Result<Redirect> {
    let mut invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::update, &invitation).await?;

    invitation_service::unpublish(&mut invitation, &user).await?;

    Ok(Redirect::to(format!("/invitations/{id}/edit?tab=publish"))
        .with("status", "Publikasi undangan ditarik kembali ke Draft."))
}

pub async fn destroy(user: Authenticated<User>, Params(id): Params<i64>) -> laravel::Result<Redirect> {
    let invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::delete, &invitation).await?;

    invitation.delete().await?;

    Ok(Redirect::to("/invitations").with("status", "Undangan berhasil dihapus."))
}

pub async fn render(user: Authenticated<User>, Params(id): Params<i64>) -> laravel::Result<View> {
    let invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::view, &invitation).await?;

    let template = Template::find_or_fail(invitation.template_id).await?;
    if !theme_config::is_valid_blade_path(&template.blade_path) {
        laravel::abort!(404, "Template undangan tidak tersedia.");
    }

    let tier = subscription::resolve_tier(&user).await?;
    let show_watermark = !tier.remove_watermark;

    render_invitation_view(&invitation, &template, None, false, show_watermark).await
}

pub async fn public_show(Params(slug): Params<String>, request: Request) -> laravel::Result<Response> {
    if invitation_service::is_reserved_slug(&slug) {
        laravel::abort!(404);
    }

    let invitation =
        Invitation::first_where(Invitation::slug.eq(&slug) & Invitation::status.eq(Invitation::STATUS_PUBLISHED))
            .await?
            .or_abort(404)?;

    if !privacy::is_request_authorized(&invitation, &request).await? {
        return Ok(privacy::locked_gate_view(&invitation, None, StatusCode::OK));
    }

    let template = Template::find(invitation.template_id).await?.or_abort(404)?;
    if !theme_config::is_valid_blade_path(&template.blade_path) {
        laravel::abort!(404, "Undangan tidak tersedia.");
    }

    let owner = User::find(invitation.user_id).await?;
    let show_watermark = match owner {
        Some(ref u) => !subscription::resolve_tier(u).await?.remove_watermark,
        None => true,
    };

    let guest_param = privacy::extract_query_param(&request, "to");
    let rendered = render_invitation_view(&invitation, &template, guest_param.as_deref(), true, show_watermark)
        .await?
        .into_response();

    let with_cookie = if invitation.is_private
        && !privacy::has_valid_unlock_cookie(&invitation, &request)
        && privacy::extract_guest_token(&request).is_some()
    {
        rendered.with_cookie(privacy::build_unlock_cookie(&invitation))
    } else {
        rendered
    };

    Ok(privacy::apply_robots_header(with_cookie, &invitation))
}

#[laravel::input]
#[validate(authenticated)]
pub struct PrivacyUpdateForm {
    #[serde(default)]
    is_private: bool,
    #[serde(default)]
    access_code: Option<String>,
    #[serde(default)]
    clear_pin: bool,
    #[serde(default)]
    private_message: Option<String>,
}

#[laravel::input]
#[validate(anyone)]
pub struct UnlockInvitationForm {
    #[serde(default)]
    access_code: Option<String>,
}

pub async fn update_privacy(
    user: Authenticated<User>,
    Params(id): Params<i64>,
    request: Request,
) -> laravel::Result<Response> {
    let expects_json = request.expects_json();
    let form: PrivacyUpdateForm = request.parse()?;

    let mut invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::update, &invitation).await?;

    let input = privacy::PrivacyUpdateInput {
        is_private: form.is_private,
        access_code: form.access_code,
        clear_pin: form.clear_pin,
        private_message: form.private_message,
    };
    privacy::update_privacy(&mut invitation, &input).await?;

    let has_pin = invitation.access_code_hash.is_some();
    let msg = if invitation.is_private {
        "Pengaturan Private Mode berhasil disimpan. Undangan kini terlindungi dan tidak diindeks."
    } else {
        "Pengaturan privasi disimpan. Undangan kini dapat diakses publik."
    };

    if expects_json {
        return Ok(Json(json!({
            "saved": true,
            "is_private": invitation.is_private,
            "has_access_code": has_pin,
            "private_message": invitation.private_message,
            "message": msg,
        }))
        .into_response());
    }

    Ok(Redirect::to(format!("/invitations/{id}/edit?tab=publish"))
        .with("status", msg)
        .into_response())
}

pub async fn unlock(Params(slug): Params<String>, request: Request) -> laravel::Result<Response> {
    if invitation_service::is_reserved_slug(&slug) {
        laravel::abort!(404);
    }

    let client_ip = request.ip();
    let expects_json = request.expects_json();
    let invitation =
        Invitation::first_where(Invitation::slug.eq(&slug) & Invitation::status.eq(Invitation::STATUS_PUBLISHED))
            .await?
            .or_abort(404)?;

    if !invitation.is_private {
        if expects_json {
            return Ok(Json(json!({ "ok": true, "redirect": format!("/{slug}") })).into_response());
        }
        return Ok(Redirect::to(format!("/{slug}")).into_response());
    }

    if let Err(too_many) = privacy::check_unlock_rate_limit(invitation.id, client_ip).await? {
        let retry_after = too_many.retry_after().as_secs().max(1);
        let msg = format!(
            "Terlalu banyak percobaan kode akses salah. Silakan tunggu sekitar {} detik sebelum mencoba lagi.",
            retry_after
        );
        if expects_json {
            return Ok(privacy::apply_robots_header_always(
                Json(json!({
                    "ok": false,
                    "message": msg,
                    "retry_after": retry_after,
                }))
                .with_status(StatusCode::TOO_MANY_REQUESTS)
                .with_header("retry-after", retry_after.to_string())
                .into_response(),
            ));
        }
        return Ok(
            privacy::locked_gate_view(&invitation, Some(msg), StatusCode::TOO_MANY_REQUESTS)
                .with_header("retry-after", retry_after.to_string()),
        );
    }

    let form: UnlockInvitationForm = request.parse()?;
    let pin = form.access_code.as_deref().map(str::trim).unwrap_or_default();

    let Some(ref stored_hash) = invitation.access_code_hash else {
        let msg = "Undangan ini hanya dapat dibuka melalui tautan khusus tamu.";
        if expects_json {
            return Ok(privacy::apply_robots_header_always(
                Json(json!({ "ok": false, "message": msg }))
                    .with_status(StatusCode::FORBIDDEN)
                    .into_response(),
            ));
        }
        return Ok(privacy::locked_gate_view(
            &invitation,
            Some(msg.to_owned()),
            StatusCode::FORBIDDEN,
        ));
    };

    if pin.is_empty() || !privacy::verify_access_code(pin, stored_hash) {
        privacy::hit_unlock_rate_limit(invitation.id, client_ip).await?;
        let msg = "Kode akses / PIN tidak sesuai. Silakan periksa kembali.";
        if expects_json {
            return Ok(privacy::apply_robots_header_always(
                Json(json!({ "ok": false, "message": msg }))
                    .with_status(StatusCode::UNPROCESSABLE_ENTITY)
                    .into_response(),
            ));
        }
        return Ok(privacy::locked_gate_view(
            &invitation,
            Some(msg.to_owned()),
            StatusCode::UNPROCESSABLE_ENTITY,
        ));
    }

    let cookie = privacy::build_unlock_cookie(&invitation);
    if expects_json {
        return Ok(privacy::apply_robots_header_always(
            Json(json!({ "ok": true, "redirect": format!("/{slug}") }))
                .with_cookie(cookie)
                .into_response(),
        ));
    }

    Ok(privacy::apply_robots_header_always(
        Redirect::to(format!("/{slug}")).with_cookie(cookie).into_response(),
    ))
}

pub async fn upload_quest_greeting_audio(
    user: Authenticated<User>,
    Params(id): Params<i64>,
    request: Request,
) -> laravel::Result<Response> {
    let expects_json = request.expects_json();
    let form: QuestGreetingUploadForm = request.validate().await?;

    let mut invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::update, &invitation).await?;

    let stored_path = quest::upload_greeting_audio(&mut invitation, form.audio).await?;
    let audio_url = quest::public_audio_url(Some(&stored_path)).await;

    if expects_json {
        return Ok(Json(json!({
            "saved": true,
            "audio_url": audio_url,
            "message": "Audio sambutan berhasil diunggah."
        }))
        .into_response());
    }

    Ok(Redirect::to(format!("/invitations/{id}/edit?tab=couple"))
        .with("status", "Audio sambutan berhasil diunggah.")
        .into_response())
}

pub async fn update_quest_greeting_script(
    user: Authenticated<User>,
    Params(id): Params<i64>,
    request: Request,
) -> laravel::Result<Response> {
    let expects_json = request.expects_json();
    let payload: QuestGreetingScriptInput = request.json()?;

    let mut invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::update, &invitation).await?;

    let lines = payload
        .lines
        .into_iter()
        .map(|l| QuestGreetingLine {
            start_ms: l.start_ms,
            end_ms: l.end_ms,
            text: l.text,
        })
        .collect();
    let saved = quest::save_greeting_script(&mut invitation, lines).await?;

    if expects_json {
        return Ok(Json(json!({
            "saved": true,
            "lines": saved,
            "message": "Teks karaoke sambutan berhasil disimpan."
        }))
        .into_response());
    }

    Ok(Redirect::to(format!("/invitations/{id}/edit?tab=couple"))
        .with("status", "Teks karaoke sambutan berhasil disimpan.")
        .into_response())
}

pub async fn delete_quest_greeting_audio(
    user: Authenticated<User>,
    Params(id): Params<i64>,
    request: Request,
) -> laravel::Result<Response> {
    let expects_json = request.expects_json();
    let mut invitation = Invitation::find_or_fail(id).await?;
    user.authorize(InvitationPolicy::update, &invitation).await?;

    quest::delete_greeting_audio(&mut invitation).await?;

    if expects_json {
        return Ok(Json(json!({
            "saved": true,
            "audio_url": serde_json::Value::Null,
            "message": "Audio sambutan berhasil dihapus."
        }))
        .into_response());
    }

    Ok(Redirect::to(format!("/invitations/{id}/edit?tab=couple"))
        .with("status", "Audio sambutan berhasil dihapus.")
        .into_response())
}

async fn render_invitation_view(
    invitation: &Invitation,
    template: &Template,
    guest_name: Option<&str>,
    is_public_view: bool,
    show_watermark: bool,
) -> laravel::Result<View> {
    let resolved_theme = theme_config::resolve_for_render(&template.theme_config);
    let data = invitation_service::build_render_data(invitation, guest_name).await?;
    let resolved_music = invitation_service::resolve_music(invitation);
    let music_enabled = resolved_music.is_some();
    let music_url = resolved_music.as_ref().map(|m| m.url.clone());
    let music_youtube_id = resolved_music.and_then(|m| m.youtube_video_id);

    let pair_label = format!("{} & {}", data.bride_nickname, data.groom_nickname);
    let page_title = format!("Undangan Pernikahan {pair_label}");
    let og_description = format!(
        "Kami mengundang Anda untuk menghadiri hari bahagia {} & {}.",
        data.bride_name, data.groom_name
    );
    let og_image = data
        .gallery
        .first()
        .map(|p| p.url.clone())
        .or_else(|| theme_config::public_thumbnail_url(template.thumbnail_path.as_deref()));

    let css_vars = theme_config::css_variables_declaration(&resolved_theme);
    let pattern_css = theme_config::pattern_css(&resolved_theme);
    let google_fonts_url = theme_config::google_fonts_url(&resolved_theme);
    let quest_greeting_audio_url = quest::public_audio_url(invitation.quest_greeting_audio_path.as_deref()).await;
    let quest_greeting_script: Vec<QuestGreetingLine> = invitation
        .quest_greeting_script
        .as_ref()
        .map(|j| j.0.clone())
        .unwrap_or_default();
    let robots_noindex = is_public_view && invitation.is_private;

    let _unused: Option<InvalidInput> = None;

    Ok(view(
        &template.blade_path,
        data! {
            template,
            invitation,
            theme_config => resolved_theme,
            css_vars,
            pattern_css,
            google_fonts_url,
            data,
            is_public_view,
            show_watermark,
            robots_noindex,
            music_enabled,
            music_url,
            music_youtube_id,
            quest_greeting_audio_url,
            quest_greeting_script,
            page_title,
            og_description,
            og_image,
        },
    ))
}

fn opt_str(raw: &str) -> Option<String> {
    let trimmed = raw.trim();
    if trimmed.is_empty() {
        None
    } else {
        Some(trimmed.to_owned())
    }
}

fn opt_ref(raw: Option<&str>) -> Option<String> {
    raw.and_then(opt_str)
}
