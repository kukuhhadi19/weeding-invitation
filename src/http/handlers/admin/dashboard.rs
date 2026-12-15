use laravel::prelude::*;
use laravel::view::View;
use serde::Serialize;

use crate::models::{Category, Invitation, SubscriptionTier, Template, Transaction, User, Wish};
use crate::services::{invitation as invitation_service, subscription};

#[derive(Serialize)]
struct RecentTransactionAdminRow {
    order_id: String,
    user_name: String,
    user_email: String,
    tier_name: String,
    formatted_amount: String,
    status: String,
    created_at_label: String,
}

pub async fn show() -> laravel::Result<View> {
    let users = User::query().order_by(User::id.desc()).get().await?;
    let total_users = users.iter().filter(|u| u.is_user()).count();
    let active_users = users.iter().filter(|u| u.is_user() && u.is_active).count();
    let inactive_users = total_users.saturating_sub(active_users);

    let total_templates = Template::query().count().await?;
    let active_templates = Template::query().filter(Template::is_active.eq(true)).count().await?;
    let total_categories = Category::query().count().await?;
    let all_invitations = Invitation::all().await?;
    let total_invitations = all_invitations.len();
    let published_invitations = all_invitations.iter().filter(|inv| inv.is_published()).count();
    let total_wishes = Wish::query().count().await?;

    let all_transactions = Transaction::query()
        .order_by(Transaction::created_at.desc())
        .get()
        .await?;

    let paid_revenue: i64 = all_transactions
        .iter()
        .filter(|t| t.status == Transaction::STATUS_SUCCESS)
        .map(|t| i64::from(t.amount))
        .sum();
    let success_tx_count = all_transactions
        .iter()
        .filter(|t| t.status == Transaction::STATUS_SUCCESS)
        .count();

    let tiers = SubscriptionTier::all().await?;

    let end_users: Vec<User> = users.iter().filter(|u| u.is_user()).take(8).cloned().collect();
    let managed_users = super::users::build_user_rows(&end_users, &tiers, &all_invitations);

    let recent_transactions: Vec<RecentTransactionAdminRow> = all_transactions
        .into_iter()
        .take(6)
        .map(|tx| {
            let u = users.iter().find(|usr| usr.id == tx.user_id);
            let tier_name = tiers
                .iter()
                .find(|t| t.id == tx.subscription_tier_id)
                .map_or_else(|| "Paket".to_owned(), |t| t.name.clone());

            RecentTransactionAdminRow {
                order_id: tx.midtrans_order_id,
                user_name: u.map_or_else(|| "Pengguna".to_owned(), |usr| usr.name.clone()),
                user_email: u.map_or_else(String::new, |usr| usr.email.clone()),
                tier_name,
                formatted_amount: subscription::format_idr(i64::from(tx.amount)),
                status: tx.status,
                created_at_label: invitation_service::format_timestamp_for_ui(tx.created_at),
            }
        })
        .collect();

    Ok(view(
        "admin.dashboard",
        data! {
            total_users,
            active_users,
            inactive_users,
            total_templates,
            active_templates,
            total_categories,
            total_invitations,
            published_invitations,
            total_wishes,
            paid_revenue_formatted => subscription::format_idr(paid_revenue),
            success_tx_count,
            managed_users,
            recent_transactions,
        },
    ))
}
