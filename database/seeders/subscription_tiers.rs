use laravel::db::seeder;
use laravel::model::create;
use serde_json::json;

use crate::models::SubscriptionTier;

#[seeder(without_events)]
pub async fn subscription_tiers() -> laravel::Result<()> {
    let specs = [
        (
            "Free",
            "free",
            0,
            1,
            5,
            false,
            false,
            false,
            "none",
            json!({ "watermark": true, "analytics": "none" }),
        ),
        (
            "Basic",
            "basic",
            49_000,
            3,
            15,
            true,
            false,
            false,
            "basic",
            json!({ "watermark": false, "analytics": "basic" }),
        ),
        (
            "Premium",
            "premium",
            99_000,
            10,
            30,
            true,
            true,
            false,
            "full",
            json!({ "watermark": false, "custom_slug": true, "analytics": "full" }),
        ),
        (
            "Enterprise",
            "enterprise",
            249_000,
            -1,
            -1,
            true,
            true,
            true,
            "full_export",
            json!({
                "watermark": false,
                "custom_slug": true,
                "priority_support": true,
                "analytics": "full_export"
            }),
        ),
    ];

    for (
        name,
        slug,
        price_monthly,
        max_active_invitations,
        max_gallery_photos,
        remove_watermark,
        custom_slug,
        priority_support,
        analytics_level,
        features_json,
    ) in specs
    {
        SubscriptionTier::update_or_create(
            SubscriptionTier::slug.eq(slug),
            create!(SubscriptionTier {
                name,
                price_monthly,
                max_active_invitations,
                max_gallery_photos,
                remove_watermark,
                custom_slug,
                priority_support,
                analytics_level,
                features_json,
                ..
            }),
        )
        .await?;
    }

    Ok(())
}
