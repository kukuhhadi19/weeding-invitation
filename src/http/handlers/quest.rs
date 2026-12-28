use laravel::prelude::*;
use laravel::view::View;
use serde_json::json;

use crate::models::{Invitation, Template, User};
use crate::services::{invitation as invitation_service, privacy, quest, theme_config};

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

pub async fn greetings_index(
    Params(slug): Params<String>,
    Query(query): Query<GreetingsPollQuery>,
    request: Request,
) -> laravel::Result<Response> {
    let invitation = find_published_invitation(&slug).await?;
    if let Some(blocked) = privacy::ensure_private_json_access(&invitation, &request).await? {
        return Ok(blocked);
    }

    let greetings = quest::list_greetings_after(invitation.id, query.after_id.max(0)).await?;
    let last_id = greetings.last().map(|g| g.id).unwrap_or(query.after_id.max(0));

    let resp = Json(json!({
        "ok": true,
        "greetings": greetings,
        "last_id": last_id,
    }))
    .into_response();
    Ok(privacy::apply_robots_header(resp, &invitation))
}

pub async fn greetings_store(Params(slug): Params<String>, request: Request) -> laravel::Result<Response> {
    let client_ip = request.ip();
    let invitation = find_published_invitation(&slug).await?;
    if let Some(blocked) = privacy::ensure_private_json_access(&invitation, &request).await? {
        return Ok(blocked);
    }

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
            let resp = Json(json!({
                "ok": false,
                "message": msg,
                "retry_after": retry_after,
            }))
            .with_status(StatusCode::TOO_MANY_REQUESTS)
            .with_header("retry-after", retry_after.to_string())
            .into_response();
            Ok(privacy::apply_robots_header(resp, &invitation))
        }
        Ok(outcome) => {
            let status = if outcome.honeypot_dropped {
                StatusCode::OK
            } else {
                StatusCode::CREATED
            };
            let resp = Json(json!({
                "ok": true,
                "greeting": outcome.greeting,
                "message": outcome.message,
            }))
            .with_status(status)
            .into_response();
            Ok(privacy::apply_robots_header(resp, &invitation))
        }
    }
}

/// 100% client-side Virtual Photobooth page (photos never leave the guest's device).
pub async fn photobooth(Params(slug): Params<String>, request: Request) -> laravel::Result<Response> {
    let invitation = find_published_invitation(&slug).await?;
    if !privacy::is_request_authorized(&invitation, &request).await? {
        return Ok(privacy::locked_gate_view(&invitation, None, StatusCode::FORBIDDEN));
    }

    let template = Template::find(invitation.template_id).await?.or_abort(404)?;
    let resolved_theme = theme_config::resolve_for_render(&template.theme_config);
    let data = invitation_service::build_render_data(&invitation, None).await?;
    let google_fonts_url = theme_config::google_fonts_url(&resolved_theme);
    let css_vars = theme_config::css_variables_declaration(&resolved_theme);

    let event_label = data
        .events
        .first()
        .map(|ev| ev.title.clone())
        .unwrap_or_else(|| "Resepsi Pernikahan".to_owned());
    let venue_label = data.primary_event_location.clone();
    let date_label = data.primary_event_date.clone();
    let back_url = format!("/{slug}");
    let couple_label = format!("{} & {}", data.bride_nickname, data.groom_nickname);
    let robots_noindex = invitation.is_private;

    let rendered = view(
        "invitation-templates.quest-photobooth",
        data! {
            invitation,
            photobooth_slug => slug,
            template,
            theme_config => resolved_theme,
            css_vars,
            google_fonts_url,
            data,
            couple_label,
            event_label,
            venue_label,
            date_label,
            back_url,
            is_preview => false,
            robots_noindex,
            page_title => format!("Photobooth — {couple_label}"),
        },
    )
    .into_response();

    Ok(privacy::apply_robots_header(rendered, &invitation))
}

/// Authenticated template preview Virtual Photobooth (lets hosts test without publishing).
pub async fn template_photobooth(user: Authenticated<User>, Params(slug): Params<String>) -> laravel::Result<View> {
    let template = Template::first_where(Template::slug.eq(&slug)).await?.or_abort(404)?;
    if !invitation_service::is_template_visible_to_user(&template, Some(&user)).await? {
        laravel::abort!(404, "Template tidak tersedia.");
    }

    let resolved_theme = theme_config::resolve_for_render(&template.theme_config);
    let data = invitation_service::dummy_invitation_data();
    let google_fonts_url = theme_config::google_fonts_url(&resolved_theme);
    let css_vars = theme_config::css_variables_declaration(&resolved_theme);

    let event_label = data
        .events
        .first()
        .map(|ev| ev.title.clone())
        .unwrap_or_else(|| "Resepsi Pernikahan".to_owned());
    let venue_label = data.primary_event_location.clone();
    let date_label = data.primary_event_date.clone();
    let back_url = format!("/templates/{slug}/render");
    let couple_label = format!("{} & {}", data.bride_nickname, data.groom_nickname);

    Ok(view(
        "invitation-templates.quest-photobooth",
        data! {
            photobooth_slug => format!("preview-{slug}"),
            template,
            theme_config => resolved_theme,
            css_vars,
            google_fonts_url,
            data,
            couple_label,
            event_label,
            venue_label,
            date_label,
            back_url,
            is_preview => true,
            robots_noindex => true,
            page_title => format!("Pratinjau Photobooth — {couple_label}"),
        },
    ))
}
