use std::collections::HashSet;
use std::net::IpAddr;
use std::sync::OnceLock;

use laravel::db::{self, col};
use laravel::model::{create, update};
use laravel::prelude::*;
use laravel::rate_limit::{self, Limit, Quota, TooManyAttempts};
use laravel::validation::InvalidInput;
use serde::{Deserialize, Serialize};

use crate::models::{Invitation, Wish};
use crate::services::invitation as invitation_service;

pub const WISHES_PER_PAGE: u64 = 10;
pub const MIN_GUEST_NAME_CHARS: usize = 2;
pub const MAX_GUEST_NAME_CHARS: usize = 80;
pub const MAX_MESSAGE_CHARS: usize = 500;
pub const RATE_LIMIT_WINDOW_SECS: i64 = 5 * 60;

#[derive(Clone, Debug, Default, Deserialize, Serialize)]
pub struct WishSubmitInput {
    #[serde(default)]
    pub guest_name: Option<String>,
    #[serde(default)]
    pub message: Option<String>,
    #[serde(default)]
    pub attendance: Option<String>,
    /// Honeypot anti-bot field; must stay empty for real guests.
    #[serde(default)]
    pub website: Option<String>,
}

#[derive(Clone, Debug, Serialize)]
pub struct PublicWishItem {
    pub id: i64,
    pub name: String,
    pub attendance: String,
    pub attendance_label: String,
    pub message: String,
    pub created_at_label: String,
}

#[derive(Clone, Debug, Serialize)]
pub struct WishesSummary {
    pub total: u64,
    pub hadir: u64,
    pub tidak_hadir: u64,
    pub belum_pasti: u64,
    pub current_page: u64,
    pub last_page: u64,
    pub has_more: bool,
    pub next_page: Option<u64>,
    pub per_page: u64,
}

impl WishesSummary {
    pub fn sample() -> Self {
        Self {
            total: 2,
            hadir: 2,
            tidak_hadir: 0,
            belum_pasti: 0,
            current_page: 1,
            last_page: 1,
            has_more: false,
            next_page: None,
            per_page: WISHES_PER_PAGE,
        }
    }
}

#[derive(Clone, Debug, Serialize)]
pub struct WishesWallPage {
    pub wishes: Vec<PublicWishItem>,
    pub summary: WishesSummary,
}

#[derive(Clone, Debug)]
pub struct ValidatedWishData {
    pub guest_name: String,
    pub message: String,
    pub attendance: String,
}

#[derive(Clone, Debug, Serialize)]
pub struct CreatedWishOutcome {
    pub honeypot_dropped: bool,
    pub pending_moderation: bool,
    pub wish: Option<PublicWishItem>,
    pub summary: WishesSummary,
    pub message: String,
}

#[derive(Clone, Debug, Serialize)]
pub struct HostWishModerationItem {
    pub id: i64,
    pub guest_name: String,
    pub attendance: String,
    pub attendance_label: String,
    pub message: String,
    pub is_visible: bool,
    pub created_at_label: String,
}

#[derive(Clone, Debug, Serialize)]
pub struct HostWishModerationState {
    pub wishes_auto_approve: bool,
    pub total: usize,
    pub visible_count: usize,
    pub hidden_count: usize,
    pub items: Vec<HostWishModerationItem>,
}

#[derive(db::FromRow)]
struct AttendanceCountRow {
    attendance: String,
    total: i64,
}

fn profanity_set() -> &'static HashSet<&'static str> {
    static SET: OnceLock<HashSet<&'static str>> = OnceLock::new();
    SET.get_or_init(|| {
        HashSet::from([
            "anjing", "anjir", "anjay", "asu", "babi", "bangsat", "bajingan", "brengsek", "kampret", "keparat",
            "sialan", "kontol", "memek", "jembut", "ngentot", "entot", "pepek", "perek", "pelacur", "lonte", "sundal",
            "jablay", "tolol", "goblok", "goblog", "bego", "idiot", "dungu", "bangke", "tai", "taik", "taek", "tahi",
            "cok", "jancok", "jancuk", "dancok", "cuk", "pukimak", "puki", "kimak", "pantek", "sundala", "bedebah",
            "biadab", "fuck", "fucking", "shit", "bitch", "asshole", "bastard", "dick", "pussy",
        ])
    })
}

fn normalize_leetspeak(token: &str) -> String {
    token
        .chars()
        .map(|ch| match ch {
            '0' => 'o',
            '1' => 'i',
            '3' => 'e',
            '4' | '@' => 'a',
            '5' | '$' => 's',
            '7' => 't',
            other => other,
        })
        .collect()
}

fn collapse_repeated_chars(token: &str) -> String {
    let mut chars: Vec<char> = token.chars().collect();
    chars.dedup();
    chars.into_iter().collect()
}

fn is_token_separator(ch: char) -> bool {
    !ch.is_alphanumeric() && ch != '@' && ch != '$'
}

/// Checks whole tokens (plus leetspeak & elongated variants) so ordinary Indonesian words
/// containing a substring of a slur are not falsely rejected.
pub fn contains_profanity(text: &str) -> bool {
    let bad = profanity_set();
    for raw_token in text.split(is_token_separator) {
        let lower = raw_token.trim_matches(['@', '$']).to_ascii_lowercase();
        let lower_raw = raw_token.to_ascii_lowercase();
        for candidate in [lower_raw.as_str(), lower.as_str()] {
            if candidate.is_empty() {
                continue;
            }
            let leet = normalize_leetspeak(candidate);
            if bad.contains(leet.as_str()) {
                return true;
            }
            let collapsed = collapse_repeated_chars(&leet);
            if bad.contains(collapsed.as_str()) || collapsed == "pusy" {
                return true;
            }
        }
    }
    false
}

pub fn sanitize_wish_text(raw: Option<&str>) -> String {
    let Some(val) = raw else {
        return String::new();
    };
    let stripped = invitation_service::strip_html_tags(val);
    stripped
        .lines()
        .map(str::trim)
        .filter(|line| !line.is_empty())
        .collect::<Vec<_>>()
        .join("\n")
}

pub fn is_honeypot_triggered(input: &WishSubmitInput) -> bool {
    input
        .website
        .as_deref()
        .map(str::trim)
        .is_some_and(|val| !val.is_empty())
}

pub fn normalize_attendance(raw: Option<&str>) -> Option<String> {
    let normalized = raw?.trim().to_ascii_lowercase().replace(' ', "_");
    match normalized.as_str() {
        Wish::ATTENDANCE_HADIR => Some(Wish::ATTENDANCE_HADIR.to_owned()),
        Wish::ATTENDANCE_TIDAK_HADIR => Some(Wish::ATTENDANCE_TIDAK_HADIR.to_owned()),
        Wish::ATTENDANCE_BELUM_PASTI => Some(Wish::ATTENDANCE_BELUM_PASTI.to_owned()),
        _ => None,
    }
}

pub fn validate_wish_input(input: &WishSubmitInput) -> laravel::Result<ValidatedWishData> {
    let guest_name = sanitize_wish_text(input.guest_name.as_deref())
        .replace('\n', " ")
        .trim()
        .to_owned();
    let message = sanitize_wish_text(input.message.as_deref());
    let attendance = normalize_attendance(input.attendance.as_deref());

    let mut errors = InvalidInput::new();

    if guest_name.is_empty() {
        errors.add("guest_name", "Nama tamu wajib diisi.");
    } else if guest_name.chars().count() < MIN_GUEST_NAME_CHARS {
        errors.add("guest_name", "Nama tamu minimal 2 karakter.");
    } else if guest_name.chars().count() > MAX_GUEST_NAME_CHARS {
        errors.add("guest_name", "Nama tamu maksimal 80 karakter.");
    } else if contains_profanity(&guest_name) {
        errors.add("guest_name", "Nama mengandung kata yang tidak pantas.");
    }

    if message.is_empty() {
        errors.add("message", "Ucapan & doa wajib diisi.");
    } else if message.chars().count() > MAX_MESSAGE_CHARS {
        errors.add("message", "Ucapan & doa maksimal 500 karakter.");
    } else if contains_profanity(&message) {
        errors.add(
            "message",
            "Ucapan mengandung kata yang tidak pantas. Mohon gunakan bahasa yang sopan.",
        );
    }

    let valid_attendance = match attendance {
        Some(value) => value,
        None => {
            errors.add("attendance", "Pilih status kehadiran yang valid.");
            String::new()
        }
    };

    if !errors.is_empty() {
        return Err(errors.into());
    }

    Ok(ValidatedWishData {
        guest_name,
        message,
        attendance: valid_attendance,
    })
}

pub fn rate_limit_key(ip: IpAddr) -> String {
    format!("wish-submit:{ip}")
}

pub fn submit_limit() -> Limit {
    Limit::per(1, RATE_LIMIT_WINDOW_SECS.seconds())
}

pub async fn check_ip_rate_limit(ip: IpAddr) -> laravel::Result<Result<Quota, TooManyAttempts>> {
    rate_limit::check(&rate_limit_key(ip), submit_limit()).await
}

pub async fn hit_ip_rate_limit(ip: IpAddr) -> laravel::Result<()> {
    rate_limit::hit(&rate_limit_key(ip), submit_limit()).await?;
    Ok(())
}

pub fn format_wait_duration(seconds: u64) -> String {
    if seconds >= 60 {
        let mins = seconds.div_ceil(60);
        format!("{mins} menit")
    } else {
        format!("{seconds} detik")
    }
}

pub fn to_public_item(wish: &Wish) -> PublicWishItem {
    PublicWishItem {
        id: wish.id,
        name: wish.guest_name.clone(),
        attendance: wish.attendance.clone(),
        attendance_label: wish.attendance_label().to_owned(),
        message: wish.message.clone(),
        created_at_label: invitation_service::format_timestamp_for_ui(wish.created_at),
    }
}

pub async fn summarize_attendance(invitation_id: i64) -> laravel::Result<(u64, u64, u64)> {
    let rows: Vec<AttendanceCountRow> = db::table("wishes")
        .select((col("attendance"), col("*").count().alias("total")))
        .filter(col("invitation_id").eq(invitation_id) & col("is_visible").eq(true))
        .group_by([col("attendance")])
        .get()
        .await?;

    let mut hadir = 0_u64;
    let mut tidak_hadir = 0_u64;
    let mut belum_pasti = 0_u64;

    for row in rows {
        let count = u64::try_from(row.total.max(0)).unwrap_or(0);
        match row.attendance.as_str() {
            Wish::ATTENDANCE_HADIR => hadir += count,
            Wish::ATTENDANCE_TIDAK_HADIR => tidak_hadir += count,
            Wish::ATTENDANCE_BELUM_PASTI => belum_pasti += count,
            _ => {}
        }
    }

    Ok((hadir, tidak_hadir, belum_pasti))
}

pub async fn load_wall_page(invitation_id: i64, page: u64) -> laravel::Result<WishesWallPage> {
    let requested_page = page.max(1);
    let paginator = Wish::query()
        .filter(Wish::invitation_id.eq(invitation_id) & Wish::is_visible.eq(true))
        .order_by(Wish::id.desc())
        .paginate(WISHES_PER_PAGE)
        .page(Some(requested_page))
        .await?;

    let (hadir, tidak_hadir, belum_pasti) = summarize_attendance(invitation_id).await?;
    let current_page = paginator.current_page();
    let last_page = paginator.last_page().max(1);
    let has_more = paginator.has_more_pages();
    let next_page = if has_more { Some(current_page + 1) } else { None };
    let total = paginator.total();
    let wishes = paginator.items().iter().map(to_public_item).collect();

    Ok(WishesWallPage {
        wishes,
        summary: WishesSummary {
            total,
            hadir,
            tidak_hadir,
            belum_pasti,
            current_page,
            last_page,
            has_more,
            next_page,
            per_page: WISHES_PER_PAGE,
        },
    })
}

pub async fn submit_wish(
    invitation: &Invitation,
    input: &WishSubmitInput,
    client_ip: IpAddr,
) -> laravel::Result<Result<CreatedWishOutcome, TooManyAttempts>> {
    if is_honeypot_triggered(input) {
        let wall = load_wall_page(invitation.id, 1).await?;
        return Ok(Ok(CreatedWishOutcome {
            honeypot_dropped: true,
            pending_moderation: false,
            wish: None,
            summary: wall.summary,
            message: "Terima kasih atas ucapan dan doa Anda.".to_owned(),
        }));
    }

    if let Err(too_many) = check_ip_rate_limit(client_ip).await? {
        return Ok(Err(too_many));
    }

    let validated = validate_wish_input(input)?;
    let is_visible = invitation.wishes_auto_approve;

    let saved = create!(Wish {
        invitation_id: invitation.id,
        guest_name: validated.guest_name,
        message: validated.message,
        attendance: validated.attendance,
        ip_address: Some(client_ip.to_string()),
        is_visible,
    })
    .await?;

    // Consume rate-limit quota only after valid wish persistence so accidental 422 typos
    // do not lock guests out for 5 minutes before submitting a valid wish.
    hit_ip_rate_limit(client_ip).await?;

    let wall = load_wall_page(invitation.id, 1).await?;

    if is_visible {
        Ok(Ok(CreatedWishOutcome {
            honeypot_dropped: false,
            pending_moderation: false,
            wish: Some(to_public_item(&saved)),
            summary: wall.summary,
            message: "Ucapan dan doa Anda berhasil dikirim!".to_owned(),
        }))
    } else {
        Ok(Ok(CreatedWishOutcome {
            honeypot_dropped: false,
            pending_moderation: true,
            wish: None,
            summary: wall.summary,
            message: "Terima kasih! Ucapan Anda telah diterima dan menunggu persetujuan mempelai.".to_owned(),
        }))
    }
}

pub fn to_moderation_item(wish: &Wish) -> HostWishModerationItem {
    HostWishModerationItem {
        id: wish.id,
        guest_name: wish.guest_name.clone(),
        attendance: wish.attendance.clone(),
        attendance_label: wish.attendance_label().to_owned(),
        message: wish.message.clone(),
        is_visible: wish.is_visible,
        created_at_label: invitation_service::format_timestamp_for_ui(wish.created_at),
    }
}

pub async fn invitation_wish_counts(invitation_id: i64) -> laravel::Result<(usize, usize)> {
    let total = Wish::query()
        .filter(Wish::invitation_id.eq(invitation_id))
        .count()
        .await?;
    let hidden = Wish::query()
        .filter(Wish::invitation_id.eq(invitation_id) & Wish::is_visible.eq(false))
        .count()
        .await?;

    Ok((
        usize::try_from(total).unwrap_or(usize::MAX),
        usize::try_from(hidden).unwrap_or(usize::MAX),
    ))
}

pub async fn moderation_state(invitation: &Invitation) -> laravel::Result<HostWishModerationState> {
    let rows = Wish::query()
        .filter(Wish::invitation_id.eq(invitation.id))
        .order_by(Wish::id.desc())
        .get()
        .await?;

    let items: Vec<HostWishModerationItem> = rows.iter().map(to_moderation_item).collect();
    let total = items.len();
    let visible_count = items.iter().filter(|item| item.is_visible).count();
    let hidden_count = total.saturating_sub(visible_count);

    Ok(HostWishModerationState {
        wishes_auto_approve: invitation.wishes_auto_approve,
        total,
        visible_count,
        hidden_count,
        items,
    })
}

pub async fn update_moderation_mode(invitation: &mut Invitation, auto_approve: bool) -> laravel::Result<()> {
    update!(invitation {
        wishes_auto_approve: auto_approve,
    })
    .await?;
    Ok(())
}

pub async fn set_wish_visibility(invitation: &Invitation, wish_id: i64, is_visible: bool) -> laravel::Result<Wish> {
    let mut wish = Wish::find_or_fail(wish_id).await?;
    if wish.invitation_id != invitation.id {
        laravel::abort!(404);
    }

    update!(wish { is_visible }).await?;
    Ok(wish)
}

pub async fn delete_wish(invitation: &Invitation, wish_id: i64) -> laravel::Result<()> {
    let wish = Wish::find_or_fail(wish_id).await?;
    if wish.invitation_id != invitation.id {
        laravel::abort!(404);
    }

    wish.delete().await?;
    Ok(())
}
