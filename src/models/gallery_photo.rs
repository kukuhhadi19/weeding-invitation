use laravel::model::{BelongsTo, Faker, Hooks, IntoCreate, create, factory, model};
use laravel::storage;
use laravel::time::Timestamp;

use crate::models::Invitation;

#[model(hooks)]
pub struct GalleryPhoto {
    pub id: i64,
    pub invitation_id: i64,
    pub photo_path: String,
    pub caption: Option<String>,
    #[default]
    pub sort_order: i32,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub invitation: BelongsTo<Invitation>,
}

impl Hooks for GalleryPhoto {
    async fn deleting(&self) -> laravel::Result<()> {
        if let Ok(disk) = storage::disk("public") {
            let _ = disk.delete(&self.photo_path).await;
        }

        Ok(())
    }
}

#[factory(GalleryPhoto)]
pub struct GalleryPhotoFactory;

impl GalleryPhotoFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<GalleryPhoto> {
        create!(GalleryPhoto {
            invitation: Invitation::factory(),
            photo_path: format!("invitations/1/gallery/sample-{}.webp", fake.number(100..999)),
            sort_order: 0,
        })
    }
}
