use laravel::prelude::*;
use serde_json::json;

use crate::models::Invitation;
use crate::services::{invitation as invitation_service, wish};

#[laravel::query]
pub struct WishesPageQuery {
    #[default = 1]
    page: u64,
}

#[laravel::input]
#[validate(anyone)]
pub struct WishSubmitForm {
    #[serde(default)]
    guest_name: Option<String>,
    #[serde(default)]
    message: Option<String>,
    #[serde(default)]
    attendance: Option<String>,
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

pub async fn index(
    Params(slug): Params<String>,
    Query(query): Query<WishesPageQuery>,
) -> laravel::Result<Json<wish::WishesWallPage>> {
    let invitation = find_published_invitation(&slug).await?;
    let wall = wish::load_wall_page(invitation.id, query.page).await?;
    Ok(Json(wall))
}

pub async fn store(Params(slug): Params<String>, request: Request) -> laravel::Result<Response> {
    let expects_json = request.expects_json();
    let client_ip = request.ip();
    let invitation = find_published_invitation(&slug).await?;

    let form: WishSubmitForm = request.parse()?;
    let input = wish::WishSubmitInput {
        guest_name: form.guest_name,
        message: form.message,
        attendance: form.attendance,
        website: form.website,
    };

    match wish::submit_wish(&invitation, &input, client_ip).await? {
        Err(too_many) => {
            let retry_after = too_many.retry_after().as_secs().max(1);
            let wait_text = wish::format_wait_duration(retry_after);
            let msg = format!(
                "Anda baru saja mengirim ucapan. Silakan tunggu sekitar {wait_text} sebelum mengirim ucapan lagi."
            );

            if expects_json {
                return Ok(Json(json!({
                    "ok": false,
                    "message": msg,
                    "retry_after": retry_after,
                }))
                .with_status(StatusCode::TOO_MANY_REQUESTS)
                .with_header("retry-after", retry_after.to_string())
                .with_header("x-ratelimit-limit", "1")
                .with_header("x-ratelimit-remaining", "0")
                .into_response());
            }

            Ok(Redirect::to(format!("/{slug}"))
                .with_fragment("wall-of-wishes")
                .with("wishes_error", msg)
                .into_response())
        }
        Ok(outcome) => {
            if expects_json {
                let status = if outcome.honeypot_dropped {
                    StatusCode::OK
                } else {
                    StatusCode::CREATED
                };

                return Ok(Json(json!({
                    "ok": true,
                    "pending_moderation": outcome.pending_moderation,
                    "wish": outcome.wish,
                    "summary": outcome.summary,
                    "message": outcome.message,
                }))
                .with_status(status)
                .into_response());
            }

            Ok(Redirect::to(format!("/{slug}"))
                .with_fragment("wall-of-wishes")
                .with("wishes_status", outcome.message)
                .into_response())
        }
    }
}
