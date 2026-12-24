use laravel::model::create;
use laravel::prelude::*;
use laravel::time::Timestamp;
use laravel::view::View;
use serde::Serialize;

use crate::models::{Category, SubscriptionTier, Template};
use crate::services::subscription;

#[derive(Serialize)]
struct TierCard {
    name: String,
    slug: String,
    price_monthly: i32,
    formatted_price: String,
    max_active_invitations: i32,
    max_gallery_photos: i32,
    remove_watermark: bool,
    custom_slug: bool,
    priority_support: bool,
    analytics_level: String,
}

#[derive(Serialize)]
struct FeaturedTemplateCard {
    name: String,
    slug: String,
    category_name: String,
    is_premium: bool,
    primary_color: String,
    secondary_color: String,
    accent_color: String,
    thumbnail_path: Option<String>,
}

pub async fn show() -> laravel::Result<View> {
    let raw_tiers = SubscriptionTier::query()
        .order_by(SubscriptionTier::price_monthly)
        .get()
        .await?;

    let tiers: Vec<TierCard> = raw_tiers
        .into_iter()
        .map(|t| TierCard {
            formatted_price: subscription::format_idr(i64::from(t.price_monthly)),
            name: t.name,
            slug: t.slug,
            price_monthly: t.price_monthly,
            max_active_invitations: t.max_active_invitations,
            max_gallery_photos: t.max_gallery_photos,
            remove_watermark: t.remove_watermark,
            custom_slug: t.custom_slug,
            priority_support: t.priority_support,
            analytics_level: t.analytics_level,
        })
        .collect();

    let total_templates = Template::query().filter(Template::is_active.eq(true)).count().await?;

    let raw_templates = Template::query()
        .filter(Template::is_active.eq(true))
        .order_by(Template::is_premium)
        .order_by(Template::id)
        .limit(6)
        .get()
        .await?;

    let categories = Category::all().await?;
    let featured_templates: Vec<FeaturedTemplateCard> = raw_templates
        .into_iter()
        .map(|tpl| {
            let category_name = categories
                .iter()
                .find(|c| c.id == tpl.category_id)
                .map_or_else(|| "Koleksi".to_owned(), |c| c.name.clone());
            FeaturedTemplateCard {
                name: tpl.name,
                slug: tpl.slug,
                category_name,
                is_premium: tpl.is_premium,
                primary_color: tpl.theme_config.primary_color,
                secondary_color: tpl.theme_config.secondary_color,
                accent_color: tpl.theme_config.accent_color,
                thumbnail_path: tpl.thumbnail_path,
            }
        })
        .collect();

    let _unused: Option<fn() -> Timestamp> = None;
    let _unused_create = create!(SubscriptionTier {
        name: "",
        slug: "",
        price_monthly: 0,
    });
    let _ = _unused_create;

    Ok(view(
        "welcome",
        data! {
            laravel_version => laravel::VERSION,
            tiers,
            featured_templates,
            total_templates,
        },
    ))
}
