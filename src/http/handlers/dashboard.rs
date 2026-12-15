use laravel::prelude::*;
use laravel::view::View;
use serde::Serialize;

use crate::models::{Invitation, Template, User};
use crate::services::{invitation as invitation_service, subscription, wish};

#[derive(Serialize)]
struct DashboardInvitationCard {
    id: i64,
    slug: String,
    status: String,
    groom_name: String,
    bride_name: String,
    template_name: String,
    wishes_count: usize,
    pending_wishes_count: usize,
    public_url: String,
    updated_label: String,
}

#[laravel::auth::page(home)]
pub async fn show(user: Authenticated<User>) -> laravel::Result<View> {
    let quota = subscription::get_quota_summary(&user, None).await?;

    let all_invitations = Invitation::query()
        .filter(Invitation::user_id.eq(user.id))
        .order_by(Invitation::updated_at.desc())
        .get()
        .await?;

    let total_invitations = all_invitations.len();
    let published_count = all_invitations.iter().filter(|inv| inv.is_published()).count();
    let draft_count = all_invitations.iter().filter(|inv| inv.is_draft()).count();

    let templates = Template::all().await?;

    let mut recent_invitations = Vec::new();
    for inv in all_invitations.into_iter().take(5) {
        let template_name = templates
            .iter()
            .find(|t| t.id == inv.template_id)
            .map_or_else(|| "Template".to_owned(), |t| t.name.clone());
        let public_url = invitation_service::public_url_for(&inv.slug, None);
        let updated_label = invitation_service::format_timestamp_for_ui(inv.updated_at);
        let (wishes_count, pending_wishes_count) = wish::invitation_wish_counts(inv.id).await?;

        recent_invitations.push(DashboardInvitationCard {
            id: inv.id,
            slug: inv.slug,
            status: inv.status,
            groom_name: inv.groom_name,
            bride_name: inv.bride_name,
            template_name,
            wishes_count,
            pending_wishes_count,
            public_url,
            updated_label,
        });
    }

    Ok(view(
        "dashboard",
        data! {
            user => &*user,
            quota,
            total_invitations,
            published_count,
            draft_count,
            recent_invitations,
        },
    ))
}
