use laravel::prelude::*;
use serde::Serialize;

use crate::models::{Invitation, SubscriptionTier, User};

#[derive(Clone, Debug, Serialize)]
pub struct TierInfo {
    pub id: i64,
    pub name: String,
    pub slug: String,
    pub price_monthly: i32,
    pub max_active_invitations: i32,
    pub max_gallery_photos: i32,
    pub remove_watermark: bool,
    pub custom_slug: bool,
    pub priority_support: bool,
    pub analytics_level: String,
}

impl From<SubscriptionTier> for TierInfo {
    fn from(t: SubscriptionTier) -> Self {
        Self {
            id: t.id,
            name: t.name,
            slug: t.slug,
            price_monthly: t.price_monthly,
            max_active_invitations: t.max_active_invitations,
            max_gallery_photos: t.max_gallery_photos,
            remove_watermark: t.remove_watermark,
            custom_slug: t.custom_slug,
            priority_support: t.priority_support,
            analytics_level: t.analytics_level,
        }
    }
}

#[derive(Clone, Debug, Serialize)]
pub struct QuotaSummary {
    pub tier: TierInfo,
    pub used: i64,
    pub limit: i32,
    pub remaining: i64,
    pub is_unlimited: bool,
    pub usage_percentage: u8,
    pub limit_reached: bool,
    pub max_gallery_photos: i32,
    pub remove_watermark: bool,
    pub custom_slug: bool,
    pub priority_support: bool,
    pub analytics_level: String,
    pub formatted_price: String,
    pub expires_label: Option<String>,
}

pub fn format_idr(amount: i64) -> String {
    if amount <= 0 {
        return "Gratis".to_owned();
    }

    let raw = amount.to_string();
    let mut grouped = String::with_capacity(raw.len() + raw.len() / 3);
    for (idx, ch) in raw.chars().rev().enumerate() {
        if idx > 0 && idx % 3 == 0 {
            grouped.push('.');
        }
        grouped.push(ch);
    }

    let formatted: String = grouped.chars().rev().collect();
    format!("Rp {formatted}")
}

pub async fn resolve_tier(user: &User) -> laravel::Result<TierInfo> {
    if let Some(tier_id) = user.subscription_tier_id
        && let Some(tier) = SubscriptionTier::find(tier_id).await?
    {
        let expired = tier.price_monthly > 0 && user.subscription_expires_at.is_some_and(|expires| expires.is_past());

        if !expired {
            return Ok(tier.into());
        }
    }

    if let Some(free_tier) = SubscriptionTier::first_where(SubscriptionTier::slug.eq("free")).await? {
        return Ok(free_tier.into());
    }

    Ok(TierInfo {
        id: 0,
        name: "Free".to_owned(),
        slug: "free".to_owned(),
        price_monthly: 0,
        max_active_invitations: 1,
        max_gallery_photos: 5,
        remove_watermark: false,
        custom_slug: false,
        priority_support: false,
        analytics_level: "none".to_owned(),
    })
}

pub async fn count_active_invitations(user: &User) -> laravel::Result<i64> {
    let total = Invitation::query()
        .filter(Invitation::user_id.eq(user.id) & Invitation::status.ne(Invitation::STATUS_ARCHIVED))
        .count()
        .await?;

    Ok(i64::try_from(total).unwrap_or(i64::MAX))
}

pub async fn can_create_invitation(user: &User, active_count: Option<i64>) -> laravel::Result<bool> {
    let tier = resolve_tier(user).await?;

    if tier.max_active_invitations == -1 {
        return Ok(true);
    }

    let used = match active_count {
        Some(count) => count,
        None => count_active_invitations(user).await?,
    };

    Ok(used < i64::from(tier.max_active_invitations))
}

pub async fn has_reached_invitation_limit(user: &User) -> laravel::Result<bool> {
    Ok(!can_create_invitation(user, None).await?)
}

pub async fn can_upload_gallery_photo(user: &User, current_count: i64) -> laravel::Result<bool> {
    let tier = resolve_tier(user).await?;

    if tier.max_gallery_photos == -1 {
        return Ok(true);
    }

    Ok(current_count < i64::from(tier.max_gallery_photos))
}

pub async fn can_use_custom_slug(user: &User) -> laravel::Result<bool> {
    Ok(resolve_tier(user).await?.custom_slug)
}

pub async fn can_use_template(user: &User, is_premium_template: bool) -> laravel::Result<bool> {
    if !is_premium_template {
        return Ok(true);
    }

    Ok(resolve_tier(user).await?.slug != "free")
}

pub async fn get_quota_summary(user: &User, active_count: Option<i64>) -> laravel::Result<QuotaSummary> {
    let tier = resolve_tier(user).await?;
    let used = match active_count {
        Some(count) => count,
        None => count_active_invitations(user).await?,
    };

    let limit = tier.max_active_invitations;
    let is_unlimited = limit == -1;
    let remaining = if is_unlimited {
        -1
    } else {
        (i64::from(limit) - used).max(0)
    };
    let limit_reached = !is_unlimited && used >= i64::from(limit);

    let usage_percentage = if is_unlimited {
        0
    } else if limit > 0 {
        let pct = ((used as f64 / f64::from(limit)) * 100.0).round() as i64;
        pct.clamp(0, 100) as u8
    } else {
        100
    };

    let formatted_price = format_idr(i64::from(tier.price_monthly));
    let expires_label = if tier.price_monthly > 0 {
        user.subscription_expires_at.map(|ts| ts.format("%d %b %Y"))
    } else {
        None
    };

    Ok(QuotaSummary {
        max_gallery_photos: tier.max_gallery_photos,
        remove_watermark: tier.remove_watermark,
        custom_slug: tier.custom_slug,
        priority_support: tier.priority_support,
        analytics_level: tier.analytics_level.clone(),
        tier,
        used,
        limit,
        remaining,
        is_unlimited,
        usage_percentage,
        limit_reached,
        formatted_price,
        expires_label,
    })
}
