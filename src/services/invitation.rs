use std::sync::OnceLock;

use ::url::Url;
use laravel::db;
use laravel::model::{create, update};
use laravel::prelude::*;
use laravel::time::{Timestamp, ZonedDateTime, civil};
use laravel::url;
use laravel::validation::InvalidInput;
use regex::Regex;
use serde::{Deserialize, Serialize};

use crate::models::{Event, GalleryPhoto, GiftAccount, Invitation, LoveStory, Template, User, Wish};
pub use crate::services::wish::{PublicWishItem as RenderWish, WishesSummary};
use crate::services::{subscription, theme_config};

pub const RESERVED_SLUGS: &[&str] = &[
    "admin",
    "api",
    "login",
    "register",
    "logout",
    "dashboard",
    "templates",
    "subscription",
    "transactions",
    "invitations",
    "profile",
    "verify-email",
    "forgot-password",
    "reset-password",
    "confirm-password",
    "email",
    "up",
    "storage",
    "livewire",
    "build",
    "assets",
    "favicon.ico",
    "robots.txt",
];

pub const MUSIC_PRESETS: &[(&str, &str)] = &[("audio/romantic-piano.wav", "Piano Romantis (Instrumen Lembut)")];

pub const EVENT_TYPES: &[&str] = &[Event::TYPE_AKAD, Event::TYPE_RESEPSI];

pub const ALLOWED_MAPS_HOSTS: &[&str] = &[
    "google.com",
    "www.google.com",
    "maps.google.com",
    "google.co.id",
    "www.google.co.id",
];

pub const MIN_LOVE_STORIES: usize = 1;
pub const MAX_LOVE_STORIES: usize = 10;
pub const MAX_GIFT_ACCOUNTS: usize = 10;

pub const TYPE_BANK: &str = "bank";
pub const TYPE_EWALLET: &str = "ewallet";

pub const BANK_PROVIDERS: &[&str] = &[
    "Bank BCA",
    "Bank BRI",
    "Bank Mandiri",
    "Bank BNI",
    "Bank BSI",
    "Bank CIMB Niaga",
    "Bank Permata",
    "Bank Danamon",
];

pub const EWALLET_PROVIDERS: &[&str] = &["GoPay", "OVO", "DANA", "ShopeePay", "LinkAja"];

#[derive(Clone, Debug, Default, Deserialize, Serialize)]
pub struct CoupleDraftInput {
    pub groom_name: String,
    #[serde(default)]
    pub groom_nickname: Option<String>,
    #[serde(default)]
    pub groom_parents: Option<String>,
    pub bride_name: String,
    #[serde(default)]
    pub bride_nickname: Option<String>,
    #[serde(default)]
    pub bride_parents: Option<String>,
    #[serde(default)]
    pub couple_story_intro: Option<String>,
    #[serde(default)]
    pub slug: Option<String>,
    #[serde(default)]
    pub music_enabled: Option<bool>,
    #[serde(default)]
    pub music_url: Option<String>,
}

#[derive(Clone, Debug, Default, Deserialize, Serialize)]
pub struct EventFormRow {
    pub is_active: bool,
    pub title: String,
    pub event_date: String,
    pub start_time: String,
    pub end_time: String,
    pub venue_name: String,
    pub venue_address: String,
    pub maps_embed_url: String,
}

#[derive(Clone, Debug, Default, Deserialize, Serialize)]
pub struct DualEventsState {
    pub akad: EventFormRow,
    pub resepsi: EventFormRow,
}

#[derive(Clone, Debug, Default, Deserialize, Serialize)]
pub struct LoveStoryFormRow {
    pub title: String,
    pub story_date: String,
    pub description: String,
    #[serde(default)]
    pub sort_order: i32,
}

#[derive(Clone, Debug, Default, Serialize)]
pub struct MapsLocation {
    pub embed_url: Option<String>,
    pub external_url: Option<String>,
    pub is_valid: bool,
}

#[derive(Clone, Debug, Serialize)]
pub struct CountdownState {
    pub status: String,
    pub label: String,
    pub event_title: Option<String>,
    pub target_iso: Option<String>,
    pub target_date_label: Option<String>,
    pub days: i64,
    pub hours: i64,
    pub minutes: i64,
    pub seconds: i64,
}

#[derive(Clone, Debug, Serialize)]
pub struct RenderEvent {
    #[serde(rename = "type")]
    pub event_type: String,
    pub title: String,
    pub date: String,
    pub time: String,
    pub venue: String,
    pub address: String,
    pub maps_embed_url: Option<String>,
    pub maps_external_url: Option<String>,
}

#[derive(Clone, Debug, Serialize)]
pub struct RenderLoveStory {
    pub year: String,
    pub date_label: String,
    pub title: String,
    pub story: String,
}

#[derive(Clone, Debug, Serialize)]
pub struct RenderGalleryPhoto {
    pub url: String,
    pub caption: Option<String>,
    pub sort_order: i32,
}

#[derive(Clone, Debug, Serialize)]
pub struct InvitationRenderData {
    pub guest_name: String,
    pub groom_name: String,
    pub groom_nickname: String,
    pub bride_name: String,
    pub bride_nickname: String,
    pub groom_parents: String,
    pub bride_parents: String,
    pub quote: String,
    pub primary_event_date: String,
    pub primary_event_location: String,
    pub countdown: CountdownState,
    pub events: Vec<RenderEvent>,
    pub love_story: Vec<RenderLoveStory>,
    pub gift_info: Vec<GiftAccount>,
    pub gallery: Vec<RenderGalleryPhoto>,
    pub wishes_auto_approve: bool,
    pub wishes_summary: WishesSummary,
    pub wishes: Vec<RenderWish>,
}

#[derive(Clone, Debug, Serialize)]
pub struct ResolvedMusic {
    pub url: String,
    pub youtube_video_id: Option<String>,
}

fn slug_regex() -> &'static Regex {
    static RE: OnceLock<Regex> = OnceLock::new();
    RE.get_or_init(|| Regex::new(r"^[a-z0-9]+(?:-[a-z0-9]+)*$").expect("valid slug regex"))
}

fn time_regex() -> &'static Regex {
    static RE: OnceLock<Regex> = OnceLock::new();
    RE.get_or_init(|| Regex::new(r"^\d{2}:\d{2}(:\d{2})?$").expect("valid time regex"))
}

fn coord_regex() -> &'static Regex {
    static RE: OnceLock<Regex> = OnceLock::new();
    RE.get_or_init(|| {
        Regex::new(r"^\s*(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$").expect("valid coord regex")
    })
}

fn iframe_src_regex() -> &'static Regex {
    static RE: OnceLock<Regex> = OnceLock::new();
    RE.get_or_init(|| Regex::new(r#"(?i)src\s*=\s*["']([^"']+)["']"#).expect("valid iframe regex"))
}

fn gift_account_regex() -> &'static Regex {
    static RE: OnceLock<Regex> = OnceLock::new();
    RE.get_or_init(|| Regex::new(r"^[0-9+\-\s]+$").expect("valid account regex"))
}

fn strip_tags_regex() -> &'static Regex {
    static RE: OnceLock<Regex> = OnceLock::new();
    RE.get_or_init(|| Regex::new(r"<[^>]*>").expect("valid strip tags regex"))
}

fn youtube_id_regex() -> &'static Regex {
    static RE: OnceLock<Regex> = OnceLock::new();
    RE.get_or_init(|| Regex::new(r"^[A-Za-z0-9_-]{6,20}$").expect("valid youtube id regex"))
}

pub fn is_youtube_host(host: &str) -> bool {
    matches!(
        host.to_ascii_lowercase().as_str(),
        "youtube.com"
            | "www.youtube.com"
            | "m.youtube.com"
            | "music.youtube.com"
            | "youtu.be"
            | "www.youtu.be"
            | "youtube-nocookie.com"
            | "www.youtube-nocookie.com"
    )
}

pub fn extract_youtube_video_id(raw: &str) -> Option<String> {
    let parsed = Url::parse(raw.trim()).ok()?;
    if !parsed.scheme().eq_ignore_ascii_case("https") {
        return None;
    }

    let host = parsed.host_str()?.to_ascii_lowercase();
    if !is_youtube_host(&host) {
        return None;
    }

    let candidate = if host == "youtu.be" || host == "www.youtu.be" {
        parsed
            .path_segments()
            .and_then(|mut segments| segments.find(|seg| !seg.is_empty()))
            .map(str::to_owned)
    } else {
        let segments: Vec<&str> = parsed
            .path_segments()
            .map(|iter| iter.filter(|s| !s.is_empty()).collect())
            .unwrap_or_default();

        match segments.as_slice() {
            ["watch", ..] | [] => parsed
                .query_pairs()
                .find(|(k, _)| k == "v")
                .map(|(_, v)| v.into_owned()),
            ["embed" | "shorts" | "live" | "v", id, ..] => Some((*id).to_owned()),
            _ => None,
        }
    }?;

    let trimmed = candidate.trim();
    if youtube_id_regex().is_match(trimmed) {
        Some(trimmed.to_owned())
    } else {
        None
    }
}

pub fn is_reserved_slug(slug: &str) -> bool {
    let lower = slug.trim().to_ascii_lowercase();
    RESERVED_SLUGS.contains(&lower.as_str())
}

pub fn normalize_slug(raw: &str) -> String {
    raw.trim().ascii().slug()
}

pub async fn slug_exists(slug: &str, ignore_id: Option<i64>) -> laravel::Result<bool> {
    let mut query = Invitation::query().filter(Invitation::slug.eq(slug));
    if let Some(id) = ignore_id {
        query = query.filter(Invitation::id.ne(id));
    }

    query.exists().await
}

pub async fn generate_unique_slug(groom: &str, bride: &str, ignore_id: Option<i64>) -> laravel::Result<String> {
    let combined = format!("{} {}", groom.trim(), bride.trim());
    let mut base = normalize_slug(&combined);

    if base.is_empty() || is_reserved_slug(&base) {
        base = "undangan-kami".to_owned();
    }

    base = base.chars().take(64).collect();
    base = base.trim_end_matches('-').to_owned();
    if base.is_empty() {
        base = "undangan-kami".to_owned();
    }

    loop {
        let suffix = laravel::str::random(5).to_ascii_lowercase();
        let candidate = format!("{base}-{suffix}");
        if !slug_exists(&candidate, ignore_id).await? && !is_reserved_slug(&candidate) {
            return Ok(candidate);
        }
    }
}

pub async fn suggest_alternative_slug(desired: &str, ignore_id: Option<i64>) -> laravel::Result<String> {
    let mut base = normalize_slug(desired);
    if base.is_empty() || is_reserved_slug(&base) {
        base = "undangan-kami".to_owned();
    }

    base = base.chars().take(68).collect();
    base = base.trim_end_matches('-').to_owned();

    let mut suffix = 2_u32;
    loop {
        let candidate = format!("{base}-{suffix}");
        if !slug_exists(&candidate, ignore_id).await? && !is_reserved_slug(&candidate) {
            return Ok(candidate);
        }
        suffix += 1;
    }
}

pub async fn validate_couple_input(
    input: &CoupleDraftInput,
    user: &User,
    existing: Option<&Invitation>,
) -> laravel::Result<CoupleDraftInput> {
    let can_custom_slug = subscription::can_use_custom_slug(user).await?;

    let groom_name = input.groom_name.trim().to_owned();
    let groom_nickname = opt_trimmed(input.groom_nickname.as_deref());
    let groom_parents = opt_trimmed(input.groom_parents.as_deref());
    let bride_name = input.bride_name.trim().to_owned();
    let bride_nickname = opt_trimmed(input.bride_nickname.as_deref());
    let bride_parents = opt_trimmed(input.bride_parents.as_deref());
    let couple_story_intro = opt_trimmed(input.couple_story_intro.as_deref());
    let music_url = opt_trimmed(input.music_url.as_deref());

    let raw_slug = opt_trimmed(input.slug.as_deref());
    let slug = if can_custom_slug {
        raw_slug.map(|value| normalize_slug(&value))
    } else {
        None
    };

    let mut errors = InvalidInput::new();

    if groom_name.is_empty() {
        errors.add("groom_name", "Nama lengkap mempelai pria wajib diisi.");
    } else if groom_name.chars().count() < 2 {
        errors.add("groom_name", "Nama lengkap mempelai pria minimal 2 karakter.");
    } else if groom_name.chars().count() > 120 {
        errors.add("groom_name", "Nama lengkap mempelai pria maksimal 120 karakter.");
    }

    if let Some(ref nick) = groom_nickname
        && nick.chars().count() > 60
    {
        errors.add("groom_nickname", "Nama panggilan mempelai pria maksimal 60 karakter.");
    }

    if let Some(ref parents) = groom_parents
        && parents.chars().count() > 255
    {
        errors.add("groom_parents", "Nama orang tua mempelai pria maksimal 255 karakter.");
    }

    if bride_name.is_empty() {
        errors.add("bride_name", "Nama lengkap mempelai wanita wajib diisi.");
    } else if bride_name.chars().count() < 2 {
        errors.add("bride_name", "Nama lengkap mempelai wanita minimal 2 karakter.");
    } else if bride_name.chars().count() > 120 {
        errors.add("bride_name", "Nama lengkap mempelai wanita maksimal 120 karakter.");
    }

    if let Some(ref nick) = bride_nickname
        && nick.chars().count() > 60
    {
        errors.add("bride_nickname", "Nama panggilan mempelai wanita maksimal 60 karakter.");
    }

    if let Some(ref parents) = bride_parents
        && parents.chars().count() > 255
    {
        errors.add("bride_parents", "Nama orang tua mempelai wanita maksimal 255 karakter.");
    }

    if let Some(ref intro) = couple_story_intro
        && intro.chars().count() > 1000
    {
        errors.add("couple_story_intro", "Kutipan / pengantar maksimal 1000 karakter.");
    }

    if can_custom_slug && let Some(ref candidate) = slug {
        let ignore_id = existing.map(|inv| inv.id);
        let len = candidate.chars().count();
        if len < 3 {
            errors.add("slug", "Slug undangan minimal 3 karakter.");
        } else if len > 80 {
            errors.add("slug", "Slug undangan maksimal 80 karakter.");
        } else if !slug_regex().is_match(candidate) {
            errors.add(
                "slug",
                "Slug undangan hanya boleh berisi huruf kecil, angka, dan tanda hubung (-).",
            );
        } else if is_reserved_slug(candidate) {
            let suggestion = suggest_alternative_slug(candidate, ignore_id).await?;
            errors.add(
                "slug",
                format!(
                    "Slug tersebut merupakan rute sistem yang dicadangkan dan tidak dapat digunakan. Alternatif tersedia: {suggestion}"
                ),
            );
        } else if slug_exists(candidate, ignore_id).await? {
            let suggestion = suggest_alternative_slug(candidate, ignore_id).await?;
            errors.add(
                "slug",
                format!("Slug undangan tersebut sudah dipakai. Alternatif tersedia: {suggestion}"),
            );
        }
    }

    if let Some(ref url_val) = music_url {
        if url_val.chars().count() > 500 {
            errors.add("music_url", "Tautan audio latar maksimal 500 karakter.");
        } else if !is_music_preset(url_val) {
            match Url::parse(url_val) {
                Err(_) => {
                    errors.add(
                        "music_url",
                        "Tautan audio latar harus berupa URL HTTPS yang valid atau pilih preset bawaan.",
                    );
                }
                Ok(parsed) if !parsed.scheme().eq_ignore_ascii_case("https") => {
                    errors.add("music_url", "Tautan audio eksternal wajib menggunakan protokol HTTPS.");
                }
                Ok(parsed) => {
                    if parsed.host_str().is_some_and(is_youtube_host) && extract_youtube_video_id(url_val).is_none() {
                        errors.add(
                            "music_url",
                            "Tautan YouTube tidak valid. Contoh yang benar: https://www.youtube.com/watch?v=06-XXOTP3Gc atau https://youtu.be/06-XXOTP3Gc.",
                        );
                    }
                }
            }
        }
    }

    if !errors.is_empty() {
        return Err(errors.into());
    }

    Ok(CoupleDraftInput {
        groom_name,
        groom_nickname,
        groom_parents,
        bride_name,
        bride_nickname,
        bride_parents,
        couple_story_intro,
        slug,
        music_enabled: input.music_enabled,
        music_url,
    })
}

pub async fn create_draft(user: &User, template: &Template, input: &CoupleDraftInput) -> laravel::Result<Invitation> {
    if !is_template_visible_to_user(template, Some(user)).await? {
        laravel::abort!(403, "Template tidak ditemukan atau sedang nonaktif.");
    }

    if !subscription::can_use_template(user, template.is_premium).await? {
        laravel::abort!(
            403,
            "Template Premium memerlukan upgrade paket langganan terlebih dahulu."
        );
    }

    let validated = validate_couple_input(input, user, None).await?;
    let can_custom_slug = subscription::can_use_custom_slug(user).await?;

    db::transaction(async |_| {
        if subscription::has_reached_invitation_limit(user).await? {
            laravel::abort!(
                403,
                "Kuota undangan aktif Anda sudah penuh. Silakan upgrade paket terlebih dahulu."
            );
        }

        let slug = match validated.slug {
            Some(ref custom) if can_custom_slug && !custom.is_empty() => custom.clone(),
            _ => {
                let g = validated
                    .groom_nickname
                    .as_deref()
                    .filter(|s| !s.is_empty())
                    .unwrap_or(&validated.groom_name);
                let b = validated
                    .bride_nickname
                    .as_deref()
                    .filter(|s| !s.is_empty())
                    .unwrap_or(&validated.bride_name);
                generate_unique_slug(g, b, None).await?
            }
        };

        let now = laravel::now().timestamp();
        create!(Invitation {
            user_id: user.id,
            template_id: template.id,
            slug,
            status: Invitation::STATUS_DRAFT,
            groom_name: validated.groom_name,
            groom_nickname: validated.groom_nickname,
            groom_parents: validated.groom_parents,
            bride_name: validated.bride_name,
            bride_nickname: validated.bride_nickname,
            bride_parents: validated.bride_parents,
            couple_story_intro: validated.couple_story_intro,
            music_enabled: false,
            wishes_auto_approve: true,
            last_autosaved_at: Some(now),
        })
        .await
    })
    .await
}

pub async fn update_draft(
    invitation: &mut Invitation,
    user: &User,
    input: &CoupleDraftInput,
) -> laravel::Result<Invitation> {
    let validated = validate_couple_input(input, user, Some(invitation)).await?;
    let can_custom_slug = subscription::can_use_custom_slug(user).await?;

    let next_slug = if can_custom_slug {
        validated
            .slug
            .clone()
            .filter(|s| !s.is_empty())
            .unwrap_or_else(|| invitation.slug.clone())
    } else {
        invitation.slug.clone()
    };

    let (next_music_enabled, next_music_url) = match validated.music_enabled {
        Some(true) => (
            true,
            Some(
                validated
                    .music_url
                    .clone()
                    .unwrap_or_else(|| "audio/romantic-piano.wav".to_owned()),
            ),
        ),
        Some(false) => (false, validated.music_url.clone()),
        None => (invitation.music_enabled, invitation.music_url.clone()),
    };

    let now = laravel::now().timestamp();
    update!(invitation {
        slug: next_slug,
        groom_name: validated.groom_name,
        groom_nickname: validated.groom_nickname,
        groom_parents: validated.groom_parents,
        bride_name: validated.bride_name,
        bride_nickname: validated.bride_nickname,
        bride_parents: validated.bride_parents,
        couple_story_intro: validated.couple_story_intro,
        music_enabled: next_music_enabled,
        music_url: next_music_url,
        last_autosaved_at: Some(now),
    })
    .await?;

    Invitation::find_or_fail(invitation.id).await
}

pub async fn is_template_visible_to_user(template: &Template, user: Option<&User>) -> laravel::Result<bool> {
    if user.is_some_and(User::is_admin) {
        return Ok(true);
    }

    if !template.is_active {
        return Ok(false);
    }

    if let Some(category) = crate::models::Category::find(template.category_id).await? {
        return Ok(category.is_active);
    }

    Ok(true)
}

pub async fn editor_events_state(invitation: &Invitation) -> laravel::Result<DualEventsState> {
    let events = load_ordered_events(invitation.id).await?;
    let akad = events.iter().find(|e| e.event_type == Event::TYPE_AKAD);
    let resepsi = events.iter().find(|e| e.event_type == Event::TYPE_RESEPSI);

    Ok(DualEventsState {
        akad: map_event_to_form(
            akad,
            EventFormRow {
                is_active: true,
                title: "Akad Nikah".to_owned(),
                event_date: String::new(),
                start_time: "08:00".to_owned(),
                end_time: "10:00".to_owned(),
                venue_name: String::new(),
                venue_address: String::new(),
                maps_embed_url: String::new(),
            },
        ),
        resepsi: map_event_to_form(
            resepsi,
            EventFormRow {
                is_active: true,
                title: "Resepsi Pernikahan".to_owned(),
                event_date: String::new(),
                start_time: "11:00".to_owned(),
                end_time: "14:00".to_owned(),
                venue_name: String::new(),
                venue_address: String::new(),
                maps_embed_url: String::new(),
            },
        ),
    })
}

pub async fn sync_events(invitation: &Invitation, input: &DualEventsState) -> laravel::Result<Vec<Event>> {
    let existing = load_ordered_events(invitation.id).await?;
    let today_jakarta = laravel::now()
        .in_tz("Asia/Jakarta")
        .map_err(laravel::Error::from)?
        .date();

    let rows = [
        (Event::TYPE_AKAD, "Akad", &input.akad, "Akad Nikah"),
        (Event::TYPE_RESEPSI, "Resepsi", &input.resepsi, "Resepsi Pernikahan"),
    ];

    let active_count = rows.iter().filter(|(_, _, r, _)| r.is_active).count();
    let mut errors = InvalidInput::new();

    if active_count == 0 {
        errors.add(
            "events",
            "Minimal satu rangkaian acara (Akad atau Resepsi) harus aktif.",
        );
    }

    for (key, label, raw, _) in &rows {
        let title = raw.title.trim();
        let event_date = raw.event_date.trim();
        let start_time = raw.start_time.trim();
        let end_time = raw.end_time.trim();
        let venue_name = raw.venue_name.trim();
        let venue_address = raw.venue_address.trim();
        let maps_raw = raw.maps_embed_url.trim();

        if !raw.is_active {
            if title.chars().count() > 100 {
                errors.add(
                    format!("events.{key}.title"),
                    format!("Judul acara {label} maksimal 100 karakter."),
                );
            }
            if !event_date.is_empty() && event_date.parse::<civil::Date>().is_err() {
                errors.add(
                    format!("events.{key}.event_date"),
                    format!("Format tanggal acara {label} tidak valid."),
                );
            }
            continue;
        }

        if title.is_empty() {
            errors.add(
                format!("events.{key}.title"),
                format!("Judul acara {label} wajib diisi."),
            );
        } else if title.chars().count() < 2 || title.chars().count() > 100 {
            errors.add(
                format!("events.{key}.title"),
                format!("Judul acara {label} harus 2 hingga 100 karakter."),
            );
        }

        if event_date.is_empty() {
            errors.add(
                format!("events.{key}.event_date"),
                format!("Tanggal acara {label} wajib diisi."),
            );
        } else {
            match event_date.parse::<civil::Date>() {
                Err(_) => {
                    errors.add(
                        format!("events.{key}.event_date"),
                        format!("Format tanggal acara {label} tidak valid."),
                    );
                }
                Ok(parsed_date) => {
                    let prev = existing.iter().find(|e| e.event_type == *key);
                    let prev_date = prev.and_then(|e| e.event_date);
                    let changed_or_activated = prev.is_none_or(|e| !e.is_active) || prev_date != Some(parsed_date);

                    if changed_or_activated && parsed_date < today_jakarta {
                        errors.add(
                            format!("events.{key}.event_date"),
                            format!("Tanggal acara {label} tidak boleh di masa lampau."),
                        );
                    }
                }
            }
        }

        if start_time.is_empty() {
            errors.add(
                format!("events.{key}.start_time"),
                format!("Waktu mulai acara {label} wajib diisi."),
            );
        } else if !time_regex().is_match(start_time) || parse_hm_time(start_time).is_none() {
            errors.add(
                format!("events.{key}.start_time"),
                format!("Format waktu mulai {label} harus JJ:MM (contoh: 08:00)."),
            );
        }

        if !end_time.is_empty() {
            if !time_regex().is_match(end_time) || parse_hm_time(end_time).is_none() {
                errors.add(
                    format!("events.{key}.end_time"),
                    format!("Format waktu selesai {label} harus JJ:MM (contoh: 10:00)."),
                );
            } else if let (Some(s), Some(e)) = (parse_hm_time(start_time), parse_hm_time(end_time))
                && e <= s
            {
                errors.add(
                    format!("events.{key}.end_time"),
                    format!("Waktu selesai {label} harus lebih akhir dari waktu mulai."),
                );
            }
        }

        if venue_name.is_empty() {
            errors.add(
                format!("events.{key}.venue_name"),
                format!("Nama lokasi / gedung {label} wajib diisi."),
            );
        } else if venue_name.chars().count() < 2 || venue_name.chars().count() > 150 {
            errors.add(
                format!("events.{key}.venue_name"),
                format!("Nama lokasi / gedung {label} harus 2 hingga 150 karakter."),
            );
        }

        if venue_address.is_empty() {
            errors.add(
                format!("events.{key}.venue_address"),
                format!("Alamat lengkap lokasi {label} wajib diisi."),
            );
        } else if venue_address.chars().count() < 5 || venue_address.chars().count() > 500 {
            errors.add(
                format!("events.{key}.venue_address"),
                format!("Alamat lengkap lokasi {label} harus 5 hingga 500 karakter."),
            );
        }

        if !maps_raw.is_empty() {
            if maps_raw.chars().count() > 1500 {
                errors.add(
                    format!("events.{key}.maps_embed_url"),
                    format!("Tautan peta {label} maksimal 1500 karakter."),
                );
            } else if !parse_maps_location(Some(maps_raw)).is_valid {
                errors.add(
                    format!("events.{key}.maps_embed_url"),
                    format!(
                        "Format lokasi Google Maps {label} tidak valid. Gunakan link Google Maps resmi, kode iframe Google Maps, atau koordinat (contoh: -6.2088, 106.8456)."
                    ),
                );
            }
        }
    }

    if !errors.is_empty() {
        return Err(errors.into());
    }

    let invitation_id = invitation.id;
    db::transaction(async |_| {
        for (key, _, raw, default_title) in &rows {
            let title_clean = raw.title.trim();
            let final_title = if title_clean.is_empty() {
                (*default_title).to_owned()
            } else {
                title_clean.to_owned()
            };
            let parsed_date = raw.event_date.trim().parse::<civil::Date>().ok();
            let start_t = parse_hm_time(raw.start_time.trim());
            let end_t = parse_hm_time(raw.end_time.trim());
            let venue_name = opt_trimmed(Some(&raw.venue_name));
            let venue_address = opt_trimmed(Some(&raw.venue_address));
            let maps_parsed = parse_maps_location(Some(raw.maps_embed_url.trim()));

            if let Some(mut record) = Event::query()
                .filter(Event::invitation_id.eq(invitation_id) & Event::event_type.eq(*key))
                .first()
                .await?
            {
                update!(record {
                    title: final_title,
                    event_date: parsed_date,
                    start_time: start_t,
                    end_time: end_t,
                    venue_name: venue_name,
                    venue_address: venue_address,
                    maps_embed_url: maps_parsed.embed_url,
                    is_active: raw.is_active,
                })
                .await?;
            } else {
                create!(Event {
                    invitation_id: invitation_id,
                    event_type: (*key).to_owned(),
                    title: final_title,
                    event_date: parsed_date,
                    start_time: start_t,
                    end_time: end_t,
                    venue_name: venue_name,
                    venue_address: venue_address,
                    maps_embed_url: maps_parsed.embed_url,
                    is_active: raw.is_active,
                })
                .await?;
            }
        }

        if let Some(mut inv) = Invitation::find(invitation_id).await? {
            let now = laravel::now().timestamp();
            update!(inv {
                last_autosaved_at: Some(now),
            })
            .await?;
        }

        load_ordered_events(invitation_id).await
    })
    .await
}

pub fn parse_maps_location(raw: Option<&str>) -> MapsLocation {
    let trimmed = raw.unwrap_or_default().trim();
    if trimmed.is_empty() {
        return MapsLocation {
            embed_url: None,
            external_url: None,
            is_valid: true,
        };
    }

    if let Some(caps) = coord_regex().captures(trimmed) {
        let lat_str = &caps[1];
        let lng_str = &caps[2];
        let lat = lat_str.parse::<f64>().unwrap_or(999.0);
        let lng = lng_str.parse::<f64>().unwrap_or(999.0);

        if !(-90.0..=90.0).contains(&lat) || !(-180.0..=180.0).contains(&lng) {
            return MapsLocation::default();
        }

        let encoded = format!("{lat_str}%2C{lng_str}");
        return MapsLocation {
            embed_url: Some(format!("https://maps.google.com/maps?q={encoded}&z=15&output=embed")),
            external_url: Some(format!("https://www.google.com/maps/search/?api=1&query={encoded}")),
            is_valid: true,
        };
    }

    let candidate = if trimmed.to_ascii_lowercase().contains("<iframe") {
        let Some(caps) = iframe_src_regex().captures(trimmed) else {
            return MapsLocation::default();
        };
        decode_html_attr(caps[1].trim())
    } else {
        trimmed.to_owned()
    };

    let Ok(parsed) = Url::parse(&candidate) else {
        return MapsLocation::default();
    };

    let scheme = parsed.scheme().to_ascii_lowercase();
    let host = parsed.host_str().unwrap_or_default().to_ascii_lowercase();
    let path_lower = parsed.path().to_ascii_lowercase();

    if scheme != "https" || !ALLOWED_MAPS_HOSTS.contains(&host.as_str()) || !path_lower.starts_with("/maps") {
        return MapsLocation::default();
    }

    if path_lower.contains("/maps/embed") {
        let query_param = parsed
            .query_pairs()
            .find(|(k, _)| k == "q")
            .or_else(|| parsed.query_pairs().find(|(k, _)| k == "pb"))
            .map(|(_, v)| v.into_owned());

        let external_url = match query_param {
            Some(q) if !q.starts_with('!') && !q.is_empty() => {
                let mut ext = Url::parse("https://www.google.com/maps/search/?api=1").expect("static valid url");
                ext.query_pairs_mut().append_pair("query", &q);
                Some(ext.into())
            }
            _ => Some("https://www.google.com/maps".to_owned()),
        };

        return MapsLocation {
            embed_url: Some(candidate),
            external_url,
            is_valid: true,
        };
    }

    let has_embed = parsed.query_pairs().any(|(k, v)| k == "output" && v == "embed");
    let embed_url = if has_embed {
        candidate.clone()
    } else {
        let mut updated = parsed.clone();
        updated.query_pairs_mut().append_pair("output", "embed");
        updated.into()
    };

    MapsLocation {
        embed_url: Some(embed_url),
        external_url: Some(candidate),
        is_valid: true,
    }
}

pub fn resolve_countdown_state(events: &[Event], reference_now: Option<ZonedDateTime>) -> CountdownState {
    let now = match reference_now {
        Some(ts) => ts.in_tz("Asia/Jakarta").unwrap_or(ts),
        None => laravel::now().in_tz("Asia/Jakarta").unwrap_or_else(|_| laravel::now()),
    };

    let mut active_dated: Vec<(&Event, ZonedDateTime)> = events
        .iter()
        .filter(|event| event.is_active)
        .filter_map(|event| event_starts_at(event).map(|start| (event, start)))
        .collect();

    active_dated.sort_by(|a, b| a.1.cmp(&b.1));

    if active_dated.is_empty() {
        return CountdownState {
            status: "unscheduled".to_owned(),
            label: "Jadwal acara belum diatur".to_owned(),
            event_title: None,
            target_iso: None,
            target_date_label: None,
            days: 0,
            hours: 0,
            minutes: 0,
            seconds: 0,
        };
    }

    let upcoming = active_dated.iter().find(|(_, starts_at)| starts_at > now);

    let Some((event, target_at)) = upcoming else {
        let (last_event, _) = active_dated.last().expect("non-empty checked above");
        let date_label = last_event
            .event_date
            .map(format_indonesian_date)
            .unwrap_or_else(|| "Tanggal belum ditentukan".to_owned());

        return CountdownState {
            status: "finished".to_owned(),
            label: "Acara telah selesai".to_owned(),
            event_title: Some(last_event.title.clone()),
            target_iso: None,
            target_date_label: Some(date_label),
            days: 0,
            hours: 0,
            minutes: 0,
            seconds: 0,
        };
    };

    let total_seconds = now.timestamp().diff_in_seconds(&target_at.timestamp()).max(0);
    let days = total_seconds / 86_400;
    let hours = (total_seconds % 86_400) / 3_600;
    let minutes = (total_seconds % 3_600) / 60;
    let seconds = total_seconds % 60;

    let date_label = event
        .event_date
        .map(format_indonesian_date)
        .unwrap_or_else(|| "Tanggal belum ditentukan".to_owned());
    let time_label = format_time_range(event.start_time, event.end_time);

    CountdownState {
        status: "upcoming".to_owned(),
        label: format!("Menuju {}", event.title),
        event_title: Some(event.title.clone()),
        target_iso: Some(target_at.timestamp().to_string()),
        target_date_label: Some(format!("{date_label} • {time_label}")),
        days,
        hours,
        minutes,
        seconds,
    }
}

pub async fn love_story_editor_state(invitation: &Invitation) -> laravel::Result<Vec<LoveStoryFormRow>> {
    let stories = load_ordered_love_stories(invitation.id).await?;
    if stories.is_empty() {
        return Ok(vec![LoveStoryFormRow {
            title: String::new(),
            story_date: String::new(),
            description: String::new(),
            sort_order: 0,
        }]);
    }

    Ok(stories
        .into_iter()
        .enumerate()
        .map(|(index, story)| LoveStoryFormRow {
            title: story.title,
            story_date: story.story_date.to_string(),
            description: story.description,
            sort_order: index as i32,
        })
        .collect())
}

pub fn gift_editor_state(invitation: &Invitation) -> Vec<GiftAccount> {
    let Some(ref accounts) = invitation.gift_info else {
        return vec![GiftAccount {
            account_type: TYPE_BANK.to_owned(),
            provider: "Bank BCA".to_owned(),
            account_number: String::new(),
            account_name: String::new(),
        }];
    };

    normalize_gift_account_list(&accounts.0)
}

pub async fn sync_love_stories(
    invitation: &Invitation,
    entries: &[LoveStoryFormRow],
) -> laravel::Result<Vec<LoveStory>> {
    let mut errors = InvalidInput::new();

    if entries.len() < MIN_LOVE_STORIES {
        errors.add("loveStories", "Timeline Kisah Cinta minimal harus memiliki 1 cerita.");
    } else if entries.len() > MAX_LOVE_STORIES {
        errors.add(
            "loveStories",
            format!("Timeline Kisah Cinta maksimal berisi {MAX_LOVE_STORIES} entri cerita."),
        );
    }

    let mut normalized = Vec::with_capacity(entries.len());
    for (index, entry) in entries.iter().enumerate() {
        let title = entry.title.trim().to_owned();
        let story_date = entry.story_date.trim().to_owned();
        let description = entry.description.trim().to_owned();

        if title.is_empty() {
            errors.add(
                format!("loveStories.{index}.title"),
                "Judul momen kisah cinta wajib diisi.",
            );
        } else if title.chars().count() < 2 {
            errors.add(
                format!("loveStories.{index}.title"),
                "Judul momen kisah cinta minimal 2 karakter.",
            );
        } else if title.chars().count() > 120 {
            errors.add(
                format!("loveStories.{index}.title"),
                "Judul momen kisah cinta maksimal 120 karakter.",
            );
        }

        let parsed_date = if story_date.is_empty() {
            errors.add(
                format!("loveStories.{index}.story_date"),
                "Tanggal momen kisah cinta wajib diisi.",
            );
            None
        } else {
            match story_date.parse::<civil::Date>() {
                Ok(d) => Some(d),
                Err(_) => {
                    errors.add(
                        format!("loveStories.{index}.story_date"),
                        "Format tanggal momen kisah cinta tidak valid.",
                    );
                    None
                }
            }
        };

        if description.is_empty() {
            errors.add(
                format!("loveStories.{index}.description"),
                "Deskripsi cerita cinta wajib diisi.",
            );
        } else if description.chars().count() < 5 {
            errors.add(
                format!("loveStories.{index}.description"),
                "Deskripsi cerita cinta minimal 5 karakter.",
            );
        } else if description.chars().count() > 1000 {
            errors.add(
                format!("loveStories.{index}.description"),
                "Deskripsi cerita cinta maksimal 1000 karakter.",
            );
        }

        if let Some(date) = parsed_date {
            normalized.push((title, date, description, index as i32));
        }
    }

    if !errors.is_empty() {
        return Err(errors.into());
    }

    let invitation_id = invitation.id;
    db::transaction(async |_| {
        let existing = load_ordered_love_stories(invitation_id).await?;
        for story in existing {
            story.delete().await?;
        }

        for (title, date, description, sort_order) in &normalized {
            create!(LoveStory {
                invitation_id: invitation_id,
                title: title.as_str(),
                story_date: *date,
                description: description.as_str(),
                sort_order: *sort_order,
            })
            .await?;
        }

        if let Some(mut inv) = Invitation::find(invitation_id).await? {
            let now = laravel::now().timestamp();
            update!(inv {
                last_autosaved_at: Some(now),
            })
            .await?;
        }

        load_ordered_love_stories(invitation_id).await
    })
    .await
}

pub async fn sync_gift_accounts(
    invitation: &mut Invitation,
    entries: &[GiftAccount],
) -> laravel::Result<Vec<GiftAccount>> {
    let mut cleaned = Vec::new();
    for item in entries {
        let provider = item.provider.trim().to_owned();
        let number = item.account_number.trim().to_owned();
        let name = item.account_name.trim().to_owned();

        if provider.is_empty() && number.is_empty() && name.is_empty() {
            continue;
        }

        let raw_type = item.account_type.trim().to_ascii_lowercase();
        let account_type = if raw_type == TYPE_BANK || raw_type == TYPE_EWALLET {
            raw_type
        } else if looks_like_ewallet(&provider) {
            TYPE_EWALLET.to_owned()
        } else {
            TYPE_BANK.to_owned()
        };

        cleaned.push(GiftAccount {
            account_type,
            provider,
            account_number: number,
            account_name: name,
        });
    }

    let mut errors = InvalidInput::new();
    if cleaned.len() > MAX_GIFT_ACCOUNTS {
        errors.add(
            "giftAccounts",
            format!("Maksimal {MAX_GIFT_ACCOUNTS} rekening atau dompet digital yang dapat ditambahkan."),
        );
    }

    for (index, item) in cleaned.iter().enumerate() {
        if item.account_type != TYPE_BANK && item.account_type != TYPE_EWALLET {
            errors.add(
                format!("giftAccounts.{index}.type"),
                "Tipe hadiah harus Transfer Bank atau E-Wallet.",
            );
        }

        let plen = item.provider.chars().count();
        if item.provider.is_empty() {
            errors.add(
                format!("giftAccounts.{index}.provider"),
                "Nama bank atau penyedia e-wallet wajib diisi.",
            );
        } else if !(2..=60).contains(&plen) {
            errors.add(
                format!("giftAccounts.{index}.provider"),
                "Nama bank / e-wallet harus 2 hingga 60 karakter.",
            );
        }

        let nlen = item.account_number.chars().count();
        if item.account_number.is_empty() {
            errors.add(
                format!("giftAccounts.{index}.account_number"),
                "Nomor rekening atau nomor e-wallet wajib diisi.",
            );
        } else if !(4..=40).contains(&nlen) {
            errors.add(
                format!("giftAccounts.{index}.account_number"),
                "Nomor rekening / e-wallet harus 4 hingga 40 digit.",
            );
        } else if !gift_account_regex().is_match(&item.account_number) {
            errors.add(
                format!("giftAccounts.{index}.account_number"),
                "Nomor rekening / e-wallet hanya boleh berisi angka, spasi, tanda (+), atau (-).",
            );
        }

        let alen = item.account_name.chars().count();
        if item.account_name.is_empty() {
            errors.add(
                format!("giftAccounts.{index}.account_name"),
                "Nama pemilik rekening / akun wajib diisi.",
            );
        } else if !(2..=120).contains(&alen) {
            errors.add(
                format!("giftAccounts.{index}.account_name"),
                "Nama pemilik rekening harus 2 hingga 120 karakter.",
            );
        }
    }

    if !errors.is_empty() {
        return Err(errors.into());
    }

    let now = laravel::now().timestamp();
    update!(invitation {
        gift_info: db::Json(cleaned.clone()),
        last_autosaved_at: Some(now),
    })
    .await?;

    Ok(cleaned)
}

pub async fn publish(invitation: &mut Invitation, user: &User) -> laravel::Result<Invitation> {
    if invitation.user_id != user.id {
        laravel::abort!(403, "Anda tidak memiliki izin mempublikasikan undangan ini.");
    }

    let template = Template::find(invitation.template_id).await?;
    let Some(tpl) = template else {
        let mut errors = InvalidInput::new();
        errors.add("publication", "Template undangan tidak valid atau belum tersedia.");
        return Err(errors.into());
    };

    if !theme_config::is_valid_blade_path(&tpl.blade_path) {
        let mut errors = InvalidInput::new();
        errors.add("publication", "Template undangan tidak valid atau belum tersedia.");
        return Err(errors.into());
    }

    if invitation.groom_name.trim().is_empty()
        || invitation.bride_name.trim().is_empty()
        || invitation.slug.trim().is_empty()
    {
        let mut errors = InvalidInput::new();
        errors.add(
            "publication",
            "Nama kedua mempelai dan slug wajib lengkap sebelum mempublikasikan undangan.",
        );
        return Err(errors.into());
    }

    if invitation.is_archived() && subscription::has_reached_invitation_limit(user).await? {
        laravel::abort!(
            403,
            "Kuota undangan aktif Anda sudah penuh. Silakan upgrade paket untuk mempublikasikan."
        );
    }

    let published_at = invitation.published_at.unwrap_or_else(|| laravel::now().timestamp());

    update!(invitation {
        status: Invitation::STATUS_PUBLISHED,
        published_at: Some(published_at),
    })
    .await?;

    Invitation::find_or_fail(invitation.id).await
}

pub async fn unpublish(invitation: &mut Invitation, user: &User) -> laravel::Result<Invitation> {
    if invitation.user_id != user.id {
        laravel::abort!(403, "Anda tidak memiliki izin menarik publikasi undangan ini.");
    }

    update!(invitation {
        status: Invitation::STATUS_DRAFT,
    })
    .await?;

    Invitation::find_or_fail(invitation.id).await
}

pub fn public_url_for(slug: &str, guest_name: Option<&str>) -> String {
    let base = url::to(&format!("/{slug}"));
    let cleaned = guest_name.unwrap_or_default().trim();
    if cleaned.is_empty() {
        return base;
    }

    let mut url = Url::parse("https://placeholder.local").expect("static valid url");
    url.query_pairs_mut().append_pair("to", cleaned);
    match url.query() {
        Some(q) => format!("{base}?{q}"),
        None => base,
    }
}

pub fn resolve_music_url(invitation: &Invitation) -> Option<String> {
    if !invitation.music_enabled {
        return None;
    }

    let raw = invitation.music_url.as_deref().unwrap_or_default().trim();
    if raw.is_empty() {
        return Some("/audio/romantic-piano.wav".to_owned());
    }

    if is_music_preset(raw) {
        return Some(format!("/{raw}"));
    }

    Url::parse(raw)
        .ok()
        .filter(|parsed| parsed.scheme().eq_ignore_ascii_case("https"))
        .map(|parsed| parsed.to_string())
}

pub fn resolve_music(invitation: &Invitation) -> Option<ResolvedMusic> {
    let raw_url = resolve_music_url(invitation)?;
    if let Some(video_id) = extract_youtube_video_id(&raw_url) {
        return Some(ResolvedMusic {
            url: format!("https://www.youtube.com/watch?v={video_id}"),
            youtube_video_id: Some(video_id),
        });
    }

    Some(ResolvedMusic {
        url: raw_url,
        youtube_video_id: None,
    })
}

pub async fn completeness_hints(invitation: &Invitation) -> laravel::Result<Vec<String>> {
    let mut hints = Vec::new();

    let has_active_event = Event::query()
        .filter(Event::invitation_id.eq(invitation.id) & Event::is_active.eq(true))
        .exists()
        .await?;
    if !has_active_event {
        hints.push("Belum ada jadwal acara Akad/Resepsi aktif (masih memakai contoh acara).".to_owned());
    }

    let has_gallery = GalleryPhoto::query()
        .filter(GalleryPhoto::invitation_id.eq(invitation.id))
        .exists()
        .await?;
    if !has_gallery {
        hints.push("Galeri foto masih kosong.".to_owned());
    }

    Ok(hints)
}

pub fn dummy_invitation_data() -> InvitationRenderData {
    let sample_zoned = laravel::now()
        .in_tz("Asia/Jakarta")
        .unwrap_or_else(|_| laravel::now())
        .plus(30.days())
        .date()
        .at(8, 0, 0, 0)
        .in_tz("Asia/Jakarta")
        .unwrap_or_else(|_| laravel::now().plus(30.days()));

    let formatted_date = format_indonesian_date(sample_zoned.date());

    InvitationRenderData {
        guest_name: "Bapak/Ibu Tamu Kehormatan".to_owned(),
        groom_name: "Raka Pratama".to_owned(),
        groom_nickname: "Raka".to_owned(),
        bride_name: "Dina Lestari".to_owned(),
        bride_nickname: "Dina".to_owned(),
        groom_parents: "Putra dari Bpk. Hendra Wijaya & Ibu Siti Aminah".to_owned(),
        bride_parents: "Putri dari Bpk. Agus Santoso & Ibu Dewi Kurnia".to_owned(),
        quote: "Dan di antara tanda-tanda kebesaran-Nya ialah Dia menciptakan pasangan-pasangan untukmu agar kamu cenderung dan merasa tenteram kepadanya.".to_owned(),
        primary_event_date: formatted_date.clone(),
        primary_event_location: "Jakarta Selatan".to_owned(),
        countdown: CountdownState {
            status: "upcoming".to_owned(),
            label: "Menuju Akad Nikah".to_owned(),
            event_title: Some("Akad Nikah".to_owned()),
            target_iso: Some(sample_zoned.timestamp().to_string()),
            target_date_label: Some(format!("{formatted_date} • 08:00 - 10:00 WIB")),
            days: 30,
            hours: 0,
            minutes: 0,
            seconds: 0,
        },
        events: vec![
            RenderEvent {
                event_type: Event::TYPE_AKAD.to_owned(),
                title: "Akad Nikah".to_owned(),
                date: formatted_date.clone(),
                time: "08:00 - 10:00 WIB".to_owned(),
                venue: "Masjid Agung Al-Azhar".to_owned(),
                address: "Jl. Sisingamangaraja No. 1, Kebayoran Baru, Jakarta Selatan".to_owned(),
                maps_embed_url: None,
                maps_external_url: Some(
                    "https://www.google.com/maps/search/?api=1&query=-6.2353,106.7989".to_owned(),
                ),
            },
            RenderEvent {
                event_type: Event::TYPE_RESEPSI.to_owned(),
                title: "Resepsi Pernikahan".to_owned(),
                date: formatted_date,
                time: "11:00 - 14:00 WIB".to_owned(),
                venue: "Balai Kartini Grand Ballroom".to_owned(),
                address: "Jl. Gatot Subroto Kav. 37, Kuningan, Jakarta Selatan".to_owned(),
                maps_embed_url: None,
                maps_external_url: Some(
                    "https://www.google.com/maps/search/?api=1&query=-6.2371,106.8271".to_owned(),
                ),
            },
        ],
        love_story: vec![
            RenderLoveStory {
                year: "Mei 2022".to_owned(),
                date_label: "14 Mei 2022".to_owned(),
                title: "Pertama Bertemu".to_owned(),
                story: "Dipertemukan dalam proyek kolaborasi kampus di Yogyakarta.".to_owned(),
            },
            RenderLoveStory {
                year: "Agustus 2025".to_owned(),
                date_label: "17 Agustus 2025".to_owned(),
                title: "Lamaran Keluarga".to_owned(),
                story: "Mengikat janji suci di hadapan kedua keluarga besar.".to_owned(),
            },
        ],
        gift_info: vec![
            GiftAccount {
                account_type: TYPE_BANK.to_owned(),
                provider: "Bank BCA".to_owned(),
                account_number: "1234567890".to_owned(),
                account_name: "Dina Lestari".to_owned(),
            },
            GiftAccount {
                account_type: TYPE_EWALLET.to_owned(),
                provider: "GoPay".to_owned(),
                account_number: "081234567890".to_owned(),
                account_name: "Raka Pratama".to_owned(),
            },
        ],
        gallery: Vec::new(),
        wishes_auto_approve: true,
        wishes_summary: WishesSummary::sample(),
        wishes: vec![
            RenderWish {
                id: 1,
                name: "Nadia Putri".to_owned(),
                attendance: Wish::ATTENDANCE_HADIR.to_owned(),
                attendance_label: "Hadir".to_owned(),
                message: "Selamat menempuh hidup baru Dina & Raka! Semoga sakinah mawaddah warahmah.".to_owned(),
                sticker_key: None,
                sticker_url: None,
                voice_note_url: None,
                voice_note_duration_sec: None,
                created_at_label: "Baru saja".to_owned(),
            },
            RenderWish {
                id: 2,
                name: "Bima Sakti".to_owned(),
                attendance: Wish::ATTENDANCE_HADIR.to_owned(),
                attendance_label: "Hadir".to_owned(),
                message: "Lancar sampai hari H, doa terbaik untuk keluarga kecil kalian nanti.".to_owned(),
                sticker_key: None,
                sticker_url: None,
                voice_note_url: None,
                voice_note_duration_sec: None,
                created_at_label: "1 jam lalu".to_owned(),
            },
        ],
    }
}

pub async fn build_render_data(
    invitation: &Invitation,
    guest_name: Option<&str>,
) -> laravel::Result<InvitationRenderData> {
    let fallback = dummy_invitation_data();
    let all_events = load_ordered_events(invitation.id).await?;
    let persisted_stories = load_ordered_love_stories(invitation.id).await?;
    let gallery_photos = load_ordered_gallery_photos(invitation.id).await?;

    let (events, primary_event_date, primary_event_location, countdown) = if all_events.is_empty() {
        (
            fallback.events.clone(),
            fallback.primary_event_date.clone(),
            fallback.primary_event_location.clone(),
            fallback.countdown.clone(),
        )
    } else {
        let active_events: Vec<Event> = all_events.into_iter().filter(|e| e.is_active).collect();
        let primary = active_events.first();
        let primary_date = primary
            .and_then(|e| e.event_date)
            .map(format_indonesian_date)
            .unwrap_or_else(|| fallback.primary_event_date.clone());
        let primary_loc = primary
            .and_then(|e| e.venue_name.as_deref())
            .filter(|v| !v.trim().is_empty())
            .map(ToOwned::to_owned)
            .unwrap_or_else(|| fallback.primary_event_location.clone());
        let countdown = resolve_countdown_state(&active_events, None);

        let rendered_events = active_events
            .into_iter()
            .map(|event| {
                let maps = parse_maps_location(event.maps_embed_url.as_deref());
                RenderEvent {
                    event_type: event.event_type,
                    title: event.title,
                    date: event
                        .event_date
                        .map(format_indonesian_date)
                        .unwrap_or_else(|| "Tanggal belum ditentukan".to_owned()),
                    time: format_time_range(event.start_time, event.end_time),
                    venue: event
                        .venue_name
                        .filter(|v| !v.trim().is_empty())
                        .unwrap_or_else(|| "Lokasi akan diinformasikan".to_owned()),
                    address: event.venue_address.unwrap_or_default(),
                    maps_embed_url: maps.embed_url,
                    maps_external_url: maps.external_url,
                }
            })
            .collect();

        (rendered_events, primary_date, primary_loc, countdown)
    };

    let love_story = if persisted_stories.is_empty() {
        fallback.love_story.clone()
    } else {
        persisted_stories
            .into_iter()
            .map(|story| RenderLoveStory {
                year: format_indonesian_month_year(story.story_date),
                date_label: format_indonesian_day_month_year(story.story_date),
                title: story.title,
                story: story.description,
            })
            .collect()
    };

    let gift_info = match invitation.gift_info {
        Some(ref list) => normalize_gift_account_list(&list.0),
        None => fallback.gift_info.clone(),
    };

    let mut gallery = Vec::with_capacity(gallery_photos.len());
    for photo in gallery_photos {
        let url = crate::services::gallery::public_photo_url(&photo.photo_path).await;
        gallery.push(RenderGalleryPhoto {
            url,
            caption: photo.caption,
            sort_order: photo.sort_order,
        });
    }

    let cleaned_guest = sanitize_guest_name(guest_name);
    let wall_page = crate::services::wish::load_wall_page(invitation.id, 1).await?;

    Ok(InvitationRenderData {
        guest_name: if cleaned_guest.is_empty() {
            fallback.guest_name
        } else {
            cleaned_guest
        },
        groom_name: non_empty_or(&invitation.groom_name, &fallback.groom_name),
        groom_nickname: invitation
            .groom_nickname
            .as_deref()
            .filter(|s| !s.trim().is_empty())
            .map(ToOwned::to_owned)
            .unwrap_or_else(|| non_empty_or(&invitation.groom_name, &fallback.groom_nickname)),
        bride_name: non_empty_or(&invitation.bride_name, &fallback.bride_name),
        bride_nickname: invitation
            .bride_nickname
            .as_deref()
            .filter(|s| !s.trim().is_empty())
            .map(ToOwned::to_owned)
            .unwrap_or_else(|| non_empty_or(&invitation.bride_name, &fallback.bride_nickname)),
        groom_parents: invitation
            .groom_parents
            .as_deref()
            .filter(|s| !s.trim().is_empty())
            .map(ToOwned::to_owned)
            .unwrap_or(fallback.groom_parents),
        bride_parents: invitation
            .bride_parents
            .as_deref()
            .filter(|s| !s.trim().is_empty())
            .map(ToOwned::to_owned)
            .unwrap_or(fallback.bride_parents),
        quote: invitation
            .couple_story_intro
            .as_deref()
            .filter(|s| !s.trim().is_empty())
            .map(ToOwned::to_owned)
            .unwrap_or(fallback.quote),
        primary_event_date,
        primary_event_location,
        countdown,
        events,
        love_story,
        gift_info,
        gallery,
        wishes_auto_approve: invitation.wishes_auto_approve,
        wishes_summary: wall_page.summary,
        wishes: wall_page.wishes,
    })
}

pub async fn load_ordered_events(invitation_id: i64) -> laravel::Result<Vec<Event>> {
    let mut events = Event::query()
        .filter(Event::invitation_id.eq(invitation_id))
        .order_by(Event::event_date)
        .order_by(Event::start_time)
        .get()
        .await?;

    events.sort_by_key(|event| match event.event_type.as_str() {
        Event::TYPE_AKAD => 0,
        _ => 1,
    });

    Ok(events)
}

pub async fn load_ordered_love_stories(invitation_id: i64) -> laravel::Result<Vec<LoveStory>> {
    LoveStory::query()
        .filter(LoveStory::invitation_id.eq(invitation_id))
        .order_by(LoveStory::sort_order)
        .order_by(LoveStory::id)
        .get()
        .await
}

pub async fn load_ordered_gallery_photos(invitation_id: i64) -> laravel::Result<Vec<GalleryPhoto>> {
    GalleryPhoto::query()
        .filter(GalleryPhoto::invitation_id.eq(invitation_id))
        .order_by(GalleryPhoto::sort_order)
        .order_by(GalleryPhoto::id)
        .get()
        .await
}

pub fn normalize_gift_account_list(raw: &[GiftAccount]) -> Vec<GiftAccount> {
    raw.iter()
        .filter_map(|item| {
            let provider = item.provider.trim().to_owned();
            let account_number = item.account_number.trim().to_owned();
            let account_name = item.account_name.trim().to_owned();

            if provider.is_empty() && account_number.is_empty() && account_name.is_empty() {
                return None;
            }

            let raw_type = item.account_type.trim().to_ascii_lowercase();
            let account_type = if raw_type == TYPE_BANK || raw_type == TYPE_EWALLET {
                raw_type
            } else if looks_like_ewallet(&provider) {
                TYPE_EWALLET.to_owned()
            } else {
                TYPE_BANK.to_owned()
            };

            Some(GiftAccount {
                account_type,
                provider,
                account_number,
                account_name,
            })
        })
        .collect()
}

pub fn format_indonesian_date(date: civil::Date) -> String {
    let day_name = match date.weekday() {
        laravel::time::Weekday::Monday => "Senin",
        laravel::time::Weekday::Tuesday => "Selasa",
        laravel::time::Weekday::Wednesday => "Rabu",
        laravel::time::Weekday::Thursday => "Kamis",
        laravel::time::Weekday::Friday => "Jumat",
        laravel::time::Weekday::Saturday => "Sabtu",
        laravel::time::Weekday::Sunday => "Minggu",
    };

    format!(
        "{day_name}, {:02} {} {}",
        date.day(),
        indonesian_month_name(date.month()),
        date.year()
    )
}

pub fn format_indonesian_day_month_year(date: civil::Date) -> String {
    format!(
        "{:02} {} {}",
        date.day(),
        indonesian_month_name(date.month()),
        date.year()
    )
}

pub fn format_indonesian_month_year(date: civil::Date) -> String {
    format!("{} {}", indonesian_month_name(date.month()), date.year())
}

pub fn format_time_range(start: Option<civil::Time>, end: Option<civil::Time>) -> String {
    let Some(s) = start else {
        return "Waktu belum ditentukan".to_owned();
    };
    let s_str = format!("{:02}:{:02}", s.hour(), s.minute());

    match end {
        Some(e) => format!("{s_str} - {:02}:{:02} WIB", e.hour(), e.minute()),
        None => format!("{s_str} WIB - Selesai"),
    }
}

pub fn format_hhmm(value: Option<civil::Time>) -> String {
    match value {
        Some(t) => format!("{:02}:{:02}", t.hour(), t.minute()),
        None => String::new(),
    }
}

pub fn format_timestamp_for_ui(ts: Timestamp) -> String {
    ts.in_tz("Asia/Jakarta")
        .map(|z| {
            format!(
                "{} {:02}:{:02} WIB",
                format_indonesian_day_month_year(z.date()),
                z.hour(),
                z.minute()
            )
        })
        .unwrap_or_else(|_| ts.format("%d %b %Y %H:%M UTC"))
}

fn event_starts_at(event: &Event) -> Option<ZonedDateTime> {
    let date = event.event_date?;
    let time = event.start_time.unwrap_or_else(|| civil::time(8, 0, 0, 0));
    date.at(time.hour(), time.minute(), 0, 0).in_tz("Asia/Jakarta").ok()
}

fn map_event_to_form(event: Option<&Event>, defaults: EventFormRow) -> EventFormRow {
    let Some(ev) = event else {
        return defaults;
    };

    EventFormRow {
        is_active: ev.is_active,
        title: if ev.title.trim().is_empty() {
            defaults.title
        } else {
            ev.title.clone()
        },
        event_date: ev.event_date.map(|d| d.to_string()).unwrap_or_default(),
        start_time: {
            let formatted = format_hhmm(ev.start_time);
            if formatted.is_empty() {
                defaults.start_time
            } else {
                formatted
            }
        },
        end_time: format_hhmm(ev.end_time),
        venue_name: ev.venue_name.clone().unwrap_or_default(),
        venue_address: ev.venue_address.clone().unwrap_or_default(),
        maps_embed_url: ev.maps_embed_url.clone().unwrap_or_default(),
    }
}

fn parse_hm_time(raw: &str) -> Option<civil::Time> {
    let trimmed = raw.trim();
    if trimmed.is_empty() {
        return None;
    }

    let hm = trimmed.get(0..5)?;
    let (h_str, m_str) = hm.split_once(':')?;
    let h = h_str.parse::<i8>().ok()?;
    let m = m_str.parse::<i8>().ok()?;
    if !(0..=23).contains(&h) || !(0..=59).contains(&m) {
        return None;
    }

    Some(civil::time(h, m, 0, 0))
}

fn decode_html_attr(value: &str) -> String {
    value
        .replace("&amp;", "&")
        .replace("&quot;", "\"")
        .replace("&#39;", "'")
        .replace("&#039;", "'")
}

fn opt_trimmed(raw: Option<&str>) -> Option<String> {
    raw.map(str::trim).filter(|s| !s.is_empty()).map(ToOwned::to_owned)
}

fn non_empty_or(value: &str, fallback: &str) -> String {
    let trimmed = value.trim();
    if trimmed.is_empty() {
        fallback.to_owned()
    } else {
        trimmed.to_owned()
    }
}

fn is_music_preset(raw: &str) -> bool {
    MUSIC_PRESETS.iter().any(|(path, _)| *path == raw)
}

fn looks_like_ewallet(provider: &str) -> bool {
    let lower = provider.to_ascii_lowercase();
    EWALLET_PROVIDERS
        .iter()
        .any(|wallet| lower.contains(&wallet.to_ascii_lowercase()))
}

pub fn strip_html_tags(raw: &str) -> String {
    strip_tags_regex().replace_all(raw, "").into_owned()
}

fn sanitize_guest_name(raw: Option<&str>) -> String {
    let Some(val) = raw else {
        return String::new();
    };
    strip_html_tags(val).trim().chars().take(80).collect()
}

fn indonesian_month_name(month: i8) -> &'static str {
    match month {
        1 => "Januari",
        2 => "Februari",
        3 => "Maret",
        4 => "April",
        5 => "Mei",
        6 => "Juni",
        7 => "Juli",
        8 => "Agustus",
        9 => "September",
        10 => "Oktober",
        11 => "November",
        12 => "Desember",
        _ => "",
    }
}
