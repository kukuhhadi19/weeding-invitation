use std::collections::HashSet;
use std::net::IpAddr;
use std::sync::OnceLock;
use std::time::{SystemTime, UNIX_EPOCH};

use laravel::db::{self, col};
use laravel::http::UploadedFile;
use laravel::model::{create, update};
use laravel::prelude::*;
use laravel::rate_limit::{self, Limit, Quota, TooManyAttempts};
use laravel::storage::{self, Bytes};
use laravel::validation::InvalidInput;
use serde::{Deserialize, Serialize};
use sha2::{Digest, Sha256};

use crate::models::{Invitation, Wish};
use crate::services::invitation as invitation_service;

pub const WISHES_PER_PAGE: u64 = 10;
pub const MIN_GUEST_NAME_CHARS: usize = 2;
pub const MAX_GUEST_NAME_CHARS: usize = 80;
pub const MAX_MESSAGE_CHARS: usize = 500;
pub const RATE_LIMIT_WINDOW_SECS: i64 = 5 * 60;
pub const MAX_VOICE_NOTE_BYTES: u64 = 2 * 1024 * 1024;
pub const MAX_VOICE_NOTE_DURATION_SEC: i32 = 60;

pub const ALLOWED_STICKERS: &[(&str, &str)] = &[
    ("sakinah", "Sakinah"),
    ("selamat", "Selamat"),
    ("doa", "Doa Baik"),
    ("cinta", "Langgeng"),
    ("sehat", "Berkah"),
    ("meriah", "Meriah"),
];

#[derive(Clone, Debug, Default, Deserialize, Serialize)]
pub struct WishSubmitInput {
    #[serde(default)]
    pub guest_name: Option<String>,
    #[serde(default)]
    pub message: Option<String>,
    #[serde(default)]
    pub attendance: Option<String>,
    #[serde(default)]
    pub sticker_key: Option<String>,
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
    pub sticker_key: Option<String>,
    pub sticker_url: Option<String>,
    pub voice_note_url: Option<String>,
    pub voice_note_duration_sec: Option<i32>,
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
    pub sticker_key: Option<String>,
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

pub fn sticker_url_for(key: &str) -> Option<String> {
    ALLOWED_STICKERS
        .iter()
        .find(|(k, _)| *k == key)
        .map(|(k, _)| format!("/images/stickers/{k}.svg"))
}

pub fn normalize_sticker_key(raw: Option<&str>) -> Option<String> {
    let trimmed = raw?.trim().to_ascii_lowercase();
    if trimmed.is_empty() {
        return None;
    }
    ALLOWED_STICKERS
        .iter()
        .find(|(k, _)| *k == trimmed)
        .map(|(k, _)| (*k).to_owned())
}

pub fn is_valid_voice_note_magic_bytes(ext: &str, bytes: &[u8]) -> bool {
    if bytes.len() < 12 {
        return false;
    }
    match ext {
        "webm" => bytes.starts_with(&[0x1A, 0x45, 0xDF, 0xA3]),
        "ogg" => bytes.starts_with(b"OggS"),
        "mp3" => bytes.starts_with(b"ID3") || (bytes[0] == 0xFF && (bytes[1] & 0xE0) == 0xE0),
        "m4a" => &bytes[4..8] == b"ftyp",
        "wav" => bytes.starts_with(b"RIFF") && &bytes[8..12] == b"WAVE",
        _ => false,
    }
}

pub fn voice_note_url_for(path: Option<&str>) -> Option<String> {
    let trimmed = path?.trim();
    if trimmed.is_empty() {
        return None;
    }
    Some(format!("/storage/{}", trimmed.trim_start_matches('/')))
}

pub fn validate_wish_input(input: &WishSubmitInput) -> laravel::Result<ValidatedWishData> {
    validate_wish_input_with_mode(input, false)
}

fn validate_wish_input_with_mode(
    input: &WishSubmitInput,
    allow_empty_message: bool,
) -> laravel::Result<ValidatedWishData> {
    let guest_name = sanitize_wish_text(input.guest_name.as_deref())
        .replace('\n', " ")
        .trim()
        .to_owned();
    let message = sanitize_wish_text(input.message.as_deref());
    let attendance = normalize_attendance(input.attendance.as_deref());
    let raw_sticker = input.sticker_key.as_deref().map(str::trim).unwrap_or_default();
    let sticker_key = normalize_sticker_key(input.sticker_key.as_deref());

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

    if !allow_empty_message && message.is_empty() {
        errors.add("message", "Ucapan & doa wajib diisi.");
    } else if message.chars().count() > MAX_MESSAGE_CHARS {
        errors.add("message", "Ucapan & doa maksimal 500 karakter.");
    } else if !message.is_empty() && contains_profanity(&message) {
        errors.add(
            "message",
            "Ucapan mengandung kata yang tidak pantas. Mohon gunakan bahasa yang sopan.",
        );
    }

    if !raw_sticker.is_empty() && sticker_key.is_none() {
        errors.add("sticker_key", "Stiker yang dipilih tidak valid.");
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

    let final_message = if allow_empty_message && message.is_empty() {
        "Mengirimkan pesan suara untuk kedua mempelai.".to_owned()
    } else {
        message
    };

    Ok(ValidatedWishData {
        guest_name,
        message: final_message,
        attendance: valid_attendance,
        sticker_key,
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
    let sticker_url = wish.sticker_key.as_deref().and_then(sticker_url_for);
    let voice_note_url = voice_note_url_for(wish.voice_note_path.as_deref());

    PublicWishItem {
        id: wish.id,
        name: wish.guest_name.clone(),
        attendance: wish.attendance.clone(),
        attendance_label: wish.attendance_label().to_owned(),
        message: wish.message.clone(),
        sticker_key: wish.sticker_key.clone(),
        sticker_url,
        voice_note_url,
        voice_note_duration_sec: wish.voice_note_duration_sec,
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
        sticker_key: validated.sticker_key,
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

pub async fn submit_voice_note_wish(
    invitation: &Invitation,
    input: &WishSubmitInput,
    file: UploadedFile,
    duration_sec: Option<i32>,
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

    let validated = validate_wish_input_with_mode(input, true)?;

    let mut errors = InvalidInput::new();
    if let Some(sec) = duration_sec
        && !(1..=MAX_VOICE_NOTE_DURATION_SEC).contains(&sec)
    {
        errors.add("duration_sec", "Durasi pesan suara maksimal 60 detik.");
    }

    if file.size() == 0 {
        errors.add("voice_note", "File pesan suara tidak boleh kosong.");
    } else if file.size() > MAX_VOICE_NOTE_BYTES {
        errors.add("voice_note", "Ukuran maksimal pesan suara adalah 2 MB.");
    }

    let ext = file.extension().map(|e| e.to_ascii_lowercase()).unwrap_or_default();
    let ext_ok = matches!(ext.as_str(), "webm" | "ogg" | "m4a" | "mp3" | "wav");
    let mime = file.content_type().map(|m| m.to_ascii_lowercase()).unwrap_or_default();
    let mime_base = mime.split(';').next().unwrap_or_default().trim();
    let mime_ok = matches!(
        mime_base,
        "audio/webm"
            | "video/webm"
            | "audio/ogg"
            | "application/ogg"
            | "audio/mp4"
            | "audio/x-m4a"
            | "audio/m4a"
            | "audio/mpeg"
            | "audio/mp3"
            | "audio/wav"
            | "audio/x-wav"
            | "audio/wave"
            | "application/octet-stream"
    );

    if !ext_ok || !mime_ok {
        errors.add(
            "voice_note",
            "Format pesan suara hanya mendukung WEBM, OGG, M4A, MP3, atau WAV.",
        );
    }

    if !errors.is_empty() {
        return Err(errors.into());
    }

    let bytes = file.bytes().await?;
    if !is_valid_voice_note_magic_bytes(&ext, &bytes) {
        let mut magic_err = InvalidInput::new();
        magic_err.add(
            "voice_note",
            "Isi file pesan suara tidak valid atau tidak sesuai format audio.",
        );
        return Err(magic_err.into());
    }

    let now_nanos = SystemTime::now()
        .duration_since(UNIX_EPOCH)
        .unwrap_or_default()
        .as_nanos();
    let mut hasher = Sha256::new();
    hasher.update(invitation.id.to_le_bytes());
    hasher.update(now_nanos.to_le_bytes());
    hasher.update(&bytes[..bytes.len().min(512)]);
    let digest = hex::encode(hasher.finalize());
    let stored_path = format!("invitations/{}/wishes/vn-{}.{ext}", invitation.id, &digest[..24]);

    let disk = storage::disk("public")?;
    disk.put(&stored_path, Bytes::from(bytes)).await?;

    let is_visible = invitation.wishes_auto_approve;
    let create_res = create!(Wish {
        invitation_id: invitation.id,
        guest_name: validated.guest_name,
        message: validated.message,
        attendance: validated.attendance,
        sticker_key: validated.sticker_key,
        voice_note_path: Some(stored_path.clone()),
        voice_note_duration_sec: duration_sec,
        ip_address: Some(client_ip.to_string()),
        is_visible,
    })
    .await;

    let saved = match create_res {
        Ok(row) => row,
        Err(err) => {
            let _ = disk.delete(&stored_path).await;
            return Err(err);
        }
    };

    hit_ip_rate_limit(client_ip).await?;
    let wall = load_wall_page(invitation.id, 1).await?;

    if is_visible {
        Ok(Ok(CreatedWishOutcome {
            honeypot_dropped: false,
            pending_moderation: false,
            wish: Some(to_public_item(&saved)),
            summary: wall.summary,
            message: "Ucapan & pesan suara Anda berhasil dikirim!".to_owned(),
        }))
    } else {
        Ok(Ok(CreatedWishOutcome {
            honeypot_dropped: false,
            pending_moderation: true,
            wish: None,
            summary: wall.summary,
            message: "Terima kasih! Pesan suara Anda menunggu persetujuan mempelai.".to_owned(),
        }))
    }
}

pub async fn delete_wish(invitation: &Invitation, wish_id: i64) -> laravel::Result<()> {
    let wish = Wish::find_or_fail(wish_id).await?;
    if wish.invitation_id != invitation.id {
        laravel::abort!(404);
    }

    let vn_path = wish.voice_note_path.clone();
    wish.delete().await?;

    if let Some(path) = vn_path
        && let Ok(disk) = storage::disk("public")
    {
        let _ = disk.delete(&path).await;
    }

    Ok(())
}
