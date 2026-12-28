use std::net::IpAddr;
use std::time::{SystemTime, UNIX_EPOCH};

use laravel::cookie::{Cookie, SameSite};
use laravel::model::update;
use laravel::prelude::*;
use laravel::rate_limit::{self, Limit, TooManyAttempts};
use laravel::validation::InvalidInput;
use serde::{Deserialize, Serialize};
use serde_json::json;
use sha2::{Digest, Sha256};
use subtle::ConstantTimeEq;

use crate::models::Invitation;
use crate::services::wish;

pub const ROBOTS_HEADER_VALUE: &str = "noindex, nofollow, noarchive";
pub const MIN_PIN_LEN: usize = 4;
pub const MAX_PIN_LEN: usize = 8;
pub const MAX_PRIVATE_MESSAGE_CHARS: usize = 280;
pub const UNLOCK_MAX_ATTEMPTS: u32 = 5;
pub const UNLOCK_WINDOW_SECS: i64 = 10 * 60;
pub const UNLOCK_COOKIE_DAYS: i64 = 7;

#[derive(Clone, Debug, Default, Deserialize, Serialize)]
pub struct PrivacyUpdateInput {
    #[serde(default)]
    pub is_private: bool,
    #[serde(default)]
    pub access_code: Option<String>,
    #[serde(default)]
    pub clear_pin: bool,
    #[serde(default)]
    pub private_message: Option<String>,
}

pub fn apply_robots_header(response: Response, invitation: &Invitation) -> Response {
    if invitation.is_private {
        response.with_header("x-robots-tag", ROBOTS_HEADER_VALUE)
    } else {
        response
    }
}

pub fn apply_robots_header_always(response: Response) -> Response {
    response.with_header("x-robots-tag", ROBOTS_HEADER_VALUE)
}

pub fn cookie_name(invitation_id: i64) -> String {
    format!("inv_access_{invitation_id}")
}

/// Fingerprint embedded inside the encrypted HttpOnly unlock cookie.
/// Changing or removing the PIN changes this value and immediately revokes older cookies.
pub fn unlock_cookie_fingerprint(invitation: &Invitation) -> String {
    let secret_part = invitation.access_code_hash.as_deref().unwrap_or("no-pin");
    let raw = format!("inv-unlock-v1:{}:{secret_part}", invitation.id);
    let digest = hex::encode(Sha256::digest(raw.as_bytes()));
    digest[..24].to_owned()
}

pub fn build_unlock_cookie(invitation: &Invitation) -> Cookie {
    Cookie::new(cookie_name(invitation.id), unlock_cookie_fingerprint(invitation))
        .path(format!("/{}", invitation.slug))
        .http_only(true)
        .same_site(SameSite::Lax)
        .max_age(UNLOCK_COOKIE_DAYS.days())
}

pub fn validate_pin(raw: &str) -> Result<String, &'static str> {
    let trimmed = raw.trim();
    let len = trimmed.chars().count();
    if !(MIN_PIN_LEN..=MAX_PIN_LEN).contains(&len) {
        return Err("Kode akses / PIN harus terdiri dari 4 hingga 8 karakter.");
    }
    if !trimmed.chars().all(|c| c.is_ascii_alphanumeric()) {
        return Err("Kode akses / PIN hanya boleh berisi huruf dan angka (tanpa spasi/simbol).");
    }
    Ok(trimmed.to_owned())
}

/// Salted SHA-256 hash (`s256$<salt_hex>$<digest_hex>`) with constant-time verification.
pub fn hash_access_code(pin: &str) -> String {
    let nanos = SystemTime::now()
        .duration_since(UNIX_EPOCH)
        .unwrap_or_default()
        .as_nanos();
    let salt_seed = format!("{}:{nanos}", laravel::str::random(32));
    let salt_full = hex::encode(Sha256::digest(salt_seed.as_bytes()));
    let salt = &salt_full[..32];
    let digest = hex::encode(Sha256::digest(format!("{salt}:{pin}").as_bytes()));
    format!("s256${salt}${digest}")
}

pub fn verify_access_code(pin: &str, stored_hash: &str) -> bool {
    let mut parts = stored_hash.split('$');
    let (Some("s256"), Some(salt), Some(expected_hex), None) = (parts.next(), parts.next(), parts.next(), parts.next())
    else {
        return false;
    };

    let candidate_hex = hex::encode(Sha256::digest(format!("{salt}:{pin}").as_bytes()));
    expected_hex.as_bytes().ct_eq(candidate_hex.as_bytes()).into()
}

pub fn sanitize_private_message(raw: Option<&str>) -> Option<String> {
    let cleaned = wish::sanitize_wish_text(raw);
    let trimmed = cleaned.trim();
    if trimmed.is_empty() {
        None
    } else {
        Some(trimmed.to_owned())
    }
}

pub fn extract_query_param(request: &Request, key: &str) -> Option<String> {
    let query = request.uri().query()?;
    url::form_urlencoded::parse(query.as_bytes())
        .find(|(k, _)| k == key)
        .map(|(_, v)| v.trim().to_owned())
        .filter(|v| !v.is_empty())
}

pub fn extract_guest_token(request: &Request) -> Option<String> {
    extract_query_param(request, "guest")
}

/// Guest token hook prepared for Issue #20 (Buku Tamu & Kirim WA).
/// Fail-closed until the `guests` table with unique per-guest tokens is migrated.
pub async fn is_valid_guest_token(_invitation: &Invitation, _token: &str) -> laravel::Result<bool> {
    Ok(false)
}

pub fn has_valid_unlock_cookie(invitation: &Invitation, request: &Request) -> bool {
    let Some(cookie_val) = request.cookie(&cookie_name(invitation.id)) else {
        return false;
    };
    let expected = unlock_cookie_fingerprint(invitation);
    cookie_val.as_bytes().ct_eq(expected.as_bytes()).into()
}

pub async fn is_request_authorized(invitation: &Invitation, request: &Request) -> laravel::Result<bool> {
    if !invitation.is_private {
        return Ok(true);
    }

    if has_valid_unlock_cookie(invitation, request) {
        return Ok(true);
    }

    if let Some(token) = extract_guest_token(request)
        && is_valid_guest_token(invitation, &token).await?
    {
        return Ok(true);
    }

    Ok(false)
}

pub fn unlock_rate_limit_key(invitation_id: i64, ip: IpAddr) -> String {
    format!("inv-unlock:{invitation_id}:{ip}")
}

pub fn unlock_limit() -> Limit {
    Limit::per(UNLOCK_MAX_ATTEMPTS, UNLOCK_WINDOW_SECS.seconds())
}

pub async fn check_unlock_rate_limit(invitation_id: i64, ip: IpAddr) -> laravel::Result<Result<(), TooManyAttempts>> {
    Ok(
        rate_limit::check(&unlock_rate_limit_key(invitation_id, ip), unlock_limit())
            .await?
            .map(|_| ()),
    )
}

pub async fn hit_unlock_rate_limit(invitation_id: i64, ip: IpAddr) -> laravel::Result<()> {
    rate_limit::hit(&unlock_rate_limit_key(invitation_id, ip), unlock_limit()).await?;
    Ok(())
}

pub fn locked_json_response() -> Response {
    apply_robots_header_always(
        Json(json!({
            "ok": false,
            "message": "Undangan ini bersifat privat. Masukkan kode akses atau buka melalui tautan tamu resmi.",
        }))
        .with_status(StatusCode::FORBIDDEN)
        .into_response(),
    )
}

/// Renders the minimal locked gate without exposing groom/bride names, date, venue, gallery, gifts, or wishes.
pub fn locked_gate_view(invitation: &Invitation, error_message: Option<String>, status: StatusCode) -> Response {
    let has_pin = invitation.access_code_hash.is_some();
    let gate_message = invitation.private_message.clone();
    let slug = invitation.slug.clone();

    let rendered = view(
        "invitation-templates.private-gate",
        data! {
            slug,
            has_pin,
            gate_message,
            error_message,
        },
    );

    apply_robots_header_always(rendered.with_status(status).into_response())
}

/// Reusable privacy guard for sub-route JSON APIs (`wishes`, `quest/greetings`, and `#21` `gifts/confirm`).
pub async fn ensure_private_json_access(
    invitation: &Invitation,
    request: &Request,
) -> laravel::Result<Option<Response>> {
    if is_request_authorized(invitation, request).await? {
        return Ok(None);
    }
    Ok(Some(locked_json_response()))
}

pub async fn update_privacy(invitation: &mut Invitation, input: &PrivacyUpdateInput) -> laravel::Result<()> {
    let mut errors = InvalidInput::new();

    let cleaned_message = sanitize_private_message(input.private_message.as_deref());
    if let Some(ref msg) = cleaned_message
        && msg.chars().count() > MAX_PRIVATE_MESSAGE_CHARS
    {
        errors.add(
            "private_message",
            format!("Pesan gerbang privat maksimal {MAX_PRIVATE_MESSAGE_CHARS} karakter."),
        );
    }

    let raw_pin = input.access_code.as_deref().map(str::trim).unwrap_or_default();
    let next_hash = if input.clear_pin {
        None
    } else if !raw_pin.is_empty() {
        match validate_pin(raw_pin) {
            Ok(valid_pin) => Some(hash_access_code(&valid_pin)),
            Err(err_msg) => {
                errors.add("access_code", err_msg);
                invitation.access_code_hash.clone()
            }
        }
    } else {
        invitation.access_code_hash.clone()
    };

    if !errors.is_empty() {
        return Err(errors.into());
    }

    update!(invitation {
        is_private: input.is_private,
        access_code_hash: next_hash,
        private_message: cleaned_message,
    })
    .await?;

    Ok(())
}
