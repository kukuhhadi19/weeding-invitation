use std::collections::HashMap;

use laravel::auth::MustVerifyEmail;
use laravel::model::update;
use laravel::prelude::*;
use laravel::validation::InvalidInput;
use laravel::view::View;
use serde::Serialize;
use serde_json::json;

use crate::models::{Invitation, SubscriptionTier, Transaction, User};
use crate::services::{invitation as invitation_service, subscription, wish};

const USERS_PER_PAGE: usize = 15;

#[derive(Serialize)]
pub struct AdminUserRowView {
    pub id: i64,
    pub name: String,
    pub email: String,
    pub role: String,
    pub is_active: bool,
    pub is_verified: bool,
    pub tier_name: String,
    pub tier_slug: String,
    pub invitations_count: usize,
    pub published_count: usize,
    pub created_at_label: String,
}

#[derive(Serialize)]
struct AdminUserInvitationRow {
    id: i64,
    slug: String,
    status: String,
    bride_name: String,
    groom_name: String,
    wishes_count: usize,
    public_url: String,
    updated_label: String,
}

#[derive(Serialize)]
struct AdminUserTransactionRow {
    order_id: String,
    tier_name: String,
    formatted_amount: String,
    status: String,
    created_at_label: String,
}

#[laravel::query]
pub struct AdminUsersQuery {
    #[default]
    q: String,
    #[default = "all".to_owned()]
    status: String,
    #[default = 1]
    page: u64,
}

pub fn build_user_rows(
    users: &[User],
    tiers: &[SubscriptionTier],
    invitations: &[Invitation],
) -> Vec<AdminUserRowView> {
    let mut inv_counts: HashMap<i64, (usize, usize)> = HashMap::new();
    for inv in invitations {
        let entry = inv_counts.entry(inv.user_id).or_insert((0, 0));
        entry.0 += 1;
        if inv.is_published() {
            entry.1 += 1;
        }
    }

    let free_tier = tiers.iter().find(|t| t.slug == "free");

    users
        .iter()
        .map(|u| {
            let tier = u
                .subscription_tier_id
                .and_then(|tid| tiers.iter().find(|t| t.id == tid))
                .or(free_tier);
            let (invitations_count, published_count) = inv_counts.get(&u.id).copied().unwrap_or((0, 0));

            AdminUserRowView {
                id: u.id,
                name: u.name.clone(),
                email: u.email.clone(),
                role: u.role.clone(),
                is_active: u.is_active,
                is_verified: u.has_verified_email(),
                tier_name: tier.map_or_else(|| "Free".to_owned(), |t| t.name.clone()),
                tier_slug: tier.map_or_else(|| "free".to_owned(), |t| t.slug.clone()),
                invitations_count,
                published_count,
                created_at_label: invitation_service::format_timestamp_for_ui(u.created_at),
            }
        })
        .collect()
}

pub async fn index(Query(query): Query<AdminUsersQuery>) -> laravel::Result<View> {
    let all_users = User::query().order_by(User::id.desc()).get().await?;
    let tiers = SubscriptionTier::all().await?;
    let invitations = Invitation::all().await?;

    let end_users_total = all_users.iter().filter(|u| u.is_user()).count();
    let active_total = all_users.iter().filter(|u| u.is_user() && u.is_active).count();
    let inactive_total = all_users.iter().filter(|u| u.is_user() && !u.is_active).count();

    let status_filter = match query.status.trim().to_ascii_lowercase().as_str() {
        "active" => "active",
        "inactive" => "inactive",
        _ => "all",
    };
    let search_lower = query.q.trim().to_ascii_lowercase();

    let all_rows = build_user_rows(&all_users, &tiers, &invitations);
    let filtered: Vec<AdminUserRowView> = all_rows
        .into_iter()
        .filter(|row| row.role == "user")
        .filter(|row| match status_filter {
            "active" => row.is_active,
            "inactive" => !row.is_active,
            _ => true,
        })
        .filter(|row| {
            if search_lower.is_empty() {
                return true;
            }
            row.name.to_ascii_lowercase().contains(&search_lower)
                || row.email.to_ascii_lowercase().contains(&search_lower)
        })
        .collect();

    let total_filtered = filtered.len();
    let total_pages = total_filtered.div_ceil(USERS_PER_PAGE).max(1);
    let current_page = usize::try_from(query.page.max(1)).unwrap_or(1).min(total_pages);
    let start = (current_page - 1) * USERS_PER_PAGE;
    let page_rows: Vec<AdminUserRowView> = filtered.into_iter().skip(start).take(USERS_PER_PAGE).collect();

    Ok(view(
        "admin.users.index",
        data! {
            users => page_rows,
            search => query.q.trim().to_owned(),
            status_filter,
            end_users_total,
            active_total,
            inactive_total,
            total_filtered,
            current_page,
            total_pages,
            has_prev => current_page > 1,
            has_next => current_page < total_pages,
            prev_page => current_page.saturating_sub(1),
            next_page => current_page + 1,
        },
    ))
}

pub async fn show(Params(id): Params<i64>) -> laravel::Result<View> {
    let target = User::find_or_fail(id).await?;
    let quota = subscription::get_quota_summary(&target, None).await?;
    let tiers = SubscriptionTier::all().await?;

    let invitations_db = Invitation::query()
        .filter(Invitation::user_id.eq(target.id))
        .order_by(Invitation::updated_at.desc())
        .get()
        .await?;

    let mut invitations = Vec::with_capacity(invitations_db.len());
    for inv in invitations_db {
        let (wishes_count, _) = wish::invitation_wish_counts(inv.id).await?;
        invitations.push(AdminUserInvitationRow {
            id: inv.id,
            slug: inv.slug.clone(),
            status: inv.status.clone(),
            bride_name: inv.bride_name,
            groom_name: inv.groom_name,
            wishes_count,
            public_url: invitation_service::public_url_for(&inv.slug, None),
            updated_label: invitation_service::format_timestamp_for_ui(inv.updated_at),
        });
    }

    let transactions_db = Transaction::query()
        .filter(Transaction::user_id.eq(target.id))
        .order_by(Transaction::created_at.desc())
        .get()
        .await?;

    let transactions: Vec<AdminUserTransactionRow> = transactions_db
        .into_iter()
        .map(|tx| {
            let tier_name = tiers
                .iter()
                .find(|t| t.id == tx.subscription_tier_id)
                .map_or_else(|| "Paket".to_owned(), |t| t.name.clone());

            AdminUserTransactionRow {
                order_id: tx.midtrans_order_id,
                tier_name,
                formatted_amount: subscription::format_idr(i64::from(tx.amount)),
                status: tx.status,
                created_at_label: invitation_service::format_timestamp_for_ui(tx.created_at),
            }
        })
        .collect();

    let joined_at_label = invitation_service::format_timestamp_for_ui(target.created_at);
    let is_verified = target.has_verified_email();

    Ok(view(
        "admin.users.show",
        data! {
            target,
            is_verified,
            joined_at_label,
            quota,
            invitations,
            transactions,
        },
    ))
}

pub async fn toggle_active(
    admin_user: Authenticated<User>,
    Params(id): Params<i64>,
    request: Request,
) -> laravel::Result<Response> {
    let expects_json = request.expects_json();
    let mut target = User::find_or_fail(id).await?;

    if target.id == admin_user.id {
        let msg = "Anda tidak dapat menonaktifkan akun administrator Anda sendiri.";
        if expects_json {
            let mut errors = InvalidInput::new();
            errors.add("user", msg);
            return Err(errors.into());
        }
        return Ok(Redirect::back().with("error", msg).into_response());
    }

    if target.is_admin() && target.is_active {
        let msg = "Akun administrator tidak dapat dinonaktifkan.";
        if expects_json {
            let mut errors = InvalidInput::new();
            errors.add("user", msg);
            return Err(errors.into());
        }
        return Ok(Redirect::back().with("error", msg).into_response());
    }

    let next_active = !target.is_active;
    update!(target { is_active: next_active }).await?;

    let msg = if next_active {
        format!("Akun {} berhasil diaktifkan kembali.", target.email)
    } else {
        format!("Akun {} berhasil dinonaktifkan.", target.email)
    };

    if expects_json {
        return Ok(Json(json!({
            "saved": true,
            "user_id": target.id,
            "is_active": next_active,
            "message": msg,
        }))
        .into_response());
    }

    Ok(Redirect::back().with("status", msg).into_response())
}
