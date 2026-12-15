use laravel::db::seeder;
use laravel::model::create;

use crate::models::{SubscriptionTier, User};

#[seeder(without_events)]
pub async fn admin_user() -> laravel::Result<()> {
    super::subscription_tiers().await?;

    let enterprise_id = SubscriptionTier::first_where(SubscriptionTier::slug.eq("enterprise"))
        .await?
        .map(|tier| tier.id);

    User::update_or_create(
        User::email.eq("admin@admin.com"),
        create!(User {
            name: "admin",
            password: "Password123#",
            email_verified_at: laravel::now(),
            role: "admin",
            is_active: true,
            subscription_tier_id: enterprise_id,
            ..
        }),
    )
    .await?;

    Ok(())
}
