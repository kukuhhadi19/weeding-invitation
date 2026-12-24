use laravel::prelude::*;
use laravel::view::View;
use serde::Serialize;
use serde_json::json;

use crate::config::midtrans::MidtransConfig;
use crate::models::{SubscriptionTier, User};
use crate::services::{midtrans, subscription};

#[derive(Serialize)]
struct TierPlanView {
    id: i64,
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
    is_current: bool,
    can_checkout: bool,
}

#[laravel::query]
pub struct SubscriptionQuery {
    #[default]
    order: String,
}

#[laravel::input]
#[validate(authenticated)]
pub struct CheckoutForm {
    #[validate(required, exists(SubscriptionTier::id))]
    tier_id: i64,
}

pub async fn show(
    user: Authenticated<User>,
    Query(SubscriptionQuery { order }): Query<SubscriptionQuery>,
) -> laravel::Result<View> {
    let midtrans_cfg = laravel::config().section::<MidtransConfig>().clone();
    let active_user = if !order.trim().is_empty() && midtrans_cfg.is_configured() {
        let _ = midtrans::sync_order_by_id_for_user(&midtrans_cfg, user.id, &order).await;
        User::find(user.id).await?.unwrap_or_else(|| (*user).clone())
    } else {
        (*user).clone()
    };
    let quota = subscription::get_quota_summary(&active_user, None).await?;
    let tiers_db = SubscriptionTier::query()
        .order_by(SubscriptionTier::price_monthly)
        .get()
        .await?;

    let plans: Vec<TierPlanView> = tiers_db
        .into_iter()
        .map(|tier| {
            let is_current = tier.id == quota.tier.id;
            let can_checkout = tier.price_monthly > 0 && midtrans_cfg.is_configured();
            TierPlanView {
                formatted_price: subscription::format_idr(i64::from(tier.price_monthly)),
                id: tier.id,
                name: tier.name,
                slug: tier.slug,
                price_monthly: tier.price_monthly,
                max_active_invitations: tier.max_active_invitations,
                max_gallery_photos: tier.max_gallery_photos,
                remove_watermark: tier.remove_watermark,
                custom_slug: tier.custom_slug,
                priority_support: tier.priority_support,
                analytics_level: tier.analytics_level,
                is_current,
                can_checkout,
            }
        })
        .collect();

    Ok(view(
        "subscription",
        data! {
            quota,
            plans,
            midtrans_client_key => midtrans_cfg.client_key.clone().unwrap_or_default(),
            midtrans_snap_js_url => midtrans_cfg.snap_js_url(),
            midtrans_is_configured => midtrans_cfg.is_configured(),
            order_notice => order,
        },
    ))
}

pub async fn checkout(user: Authenticated<User>, request: Request) -> laravel::Result<Response> {
    let expects_json = request.expects_json();
    let form: CheckoutForm = request.validate().await?;
    let midtrans_cfg = laravel::config().section::<MidtransConfig>().clone();
    let tier = SubscriptionTier::find_or_fail(form.tier_id).await?;
    let finish_base_url = laravel::url::to("/subscription");

    let transaction = midtrans::initiate_checkout(&midtrans_cfg, &user, &tier, &finish_base_url).await?;

    if expects_json {
        return Ok(Json(json!({
            "order_id": transaction.midtrans_order_id,
            "snap_token": transaction.snap_token,
            "redirect_url": format!("/subscription?order={}", transaction.midtrans_order_id),
        }))
        .into_response());
    }

    Ok(
        Redirect::to(format!("/subscription?order={}", transaction.midtrans_order_id))
            .with(
                "status",
                format!("Transaksi {} berhasil dibuat.", transaction.midtrans_order_id),
            )
            .into_response(),
    )
}
