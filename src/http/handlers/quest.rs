use laravel::prelude::*;
use serde_json::json;

use crate::models::Invitation;
use crate::services::{invitation as invitation_service, quest};

#[laravel::query]
pub struct GreetingsPollQuery {
    #[default = 0]
    after_id: i64,
}

#[laravel::input]
#[validate(anyone)]
pub struct GreetingSubmitForm {
    #[serde(default)]
    guest_name: Option<String>,
    #[serde(default)]
    emote: Option<String>,
    #[serde(default)]
    message: Option<String>,
    #[serde(default)]
    website: Option<String>,
}

async fn find_published_invitation(slug: &str) -> laravel::Result<Invitation> {
    if invitation_service::is_reserved_slug(slug) {
        laravel::abort!(404);
    }

    Invitation::first_where(Invitation::slug.eq(slug) & Invitation::status.eq(Invitation::STATUS_PUBLISHED))
        .await?
        .or_abort(404)
}

/// Privacy Guard hook prepared for Issue #19 (Private Mode).
/// Once `invitations.is_private` is added, unauthorized requests will return HTTP 403 here.
fn ensure_public_access(_invitation: &Invitation, _request: &Request) -> laravel::Result<()> {
    Ok(())
}

pub async fn greetings_index(
    Params(slug): Params<String>,
    Query(query): Query<GreetingsPollQuery>,
    request: Request,
) -> laravel::Result<Json<serde_json::Value>> {
    let invitation = find_published_invitation(&slug).await?;
    ensure_public_access(&invitation, &request)?;

    let greetings = quest::list_greetings_after(invitation.id, query.after_id.max(0)).await?;
    let last_id = greetings.last().map(|g| g.id).unwrap_or(query.after_id.max(0));

    Ok(Json(json!({
        "ok": true,
        "greetings": greetings,
        "last_id": last_id,
    })))
}

pub async fn greetings_store(Params(slug): Params<String>, request: Request) -> laravel::Result<Response> {
    let client_ip = request.ip();
    let invitation = find_published_invitation(&slug).await?;
    ensure_public_access(&invitation, &request)?;

    let form: GreetingSubmitForm = request.parse()?;
    let input = quest::QuestGreetingSubmitInput {
        guest_name: form.guest_name,
        emote: form.emote,
        message: form.message,
        website: form.website,
    };

    match quest::submit_greeting(&invitation, &input, Some(client_ip)).await? {
        Err(too_many) => {
            let retry_after = too_many.retry_after().as_secs().max(1);
            let msg = format!("Tunggu {retry_after} detik sebelum mengirim sapaan berikutnya.");
            Ok(Json(json!({
                "ok": false,
                "message": msg,
                "retry_after": retry_after,
            }))
            .with_status(StatusCode::TOO_MANY_REQUESTS)
            .with_header("retry-after", retry_after.to_string())
            .into_response())
        }
        Ok(outcome) => {
            let status = if outcome.honeypot_dropped {
                StatusCode::OK
            } else {
                StatusCode::CREATED
            };
            Ok(Json(json!({
                "ok": true,
                "greeting": outcome.greeting,
                "message": outcome.message,
            }))
            .with_status(status)
            .into_response())
        }
    }
}
