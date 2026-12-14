use laravel::model::{Faker, HasMany, IntoCreate, create, factory, model};
use laravel::time::Timestamp;

use crate::models::{Transaction, User};

#[model]
pub struct SubscriptionTier {
    pub id: i64,
    pub name: String,
    pub slug: String,
    #[default]
    pub price_monthly: i32,
    #[default]
    pub max_active_invitations: i32,
    #[default]
    pub max_gallery_photos: i32,
    #[default]
    pub remove_watermark: bool,
    #[default]
    pub custom_slug: bool,
    #[default]
    pub priority_support: bool,
    #[default]
    pub analytics_level: String,
    pub features_json: Option<serde_json::Value>,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[has_many]
    pub users: HasMany<User>,
    #[has_many]
    pub transactions: HasMany<Transaction>,
}

#[factory(SubscriptionTier)]
pub struct SubscriptionTierFactory;

impl SubscriptionTierFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<SubscriptionTier> {
        let name = fake.words(2);
        let slug = format!("{}-{}", name.to_lowercase().replace(' ', "-"), fake.number(100..999));

        create!(SubscriptionTier {
            name,
            slug,
            price_monthly: 0,
            max_active_invitations: 1,
            max_gallery_photos: 5,
            remove_watermark: false,
            custom_slug: false,
            priority_support: false,
            analytics_level: "none",
        })
    }
}
