use std::net::IpAddr;
use std::time::{SystemTime, UNIX_EPOCH};

use laravel::db;
use laravel::http::UploadedFile;
use laravel::model::{create, update};
use laravel::prelude::*;
use laravel::rate_limit::{self, Limit, TooManyAttempts};
use laravel::storage::{self, Bytes};
use laravel::validation::InvalidInput;
use serde::{Deserialize, Serialize};
use sha2::{Digest, Sha256};

use crate::models::{Invitation, QuestGreeting, QuestGreetingLine};
use crate::services::{invitation as invitation_service, wish};

pub const MAX_GREETING_AUDIO_BYTES: u64 = 5 * 1024 * 1024;
pub const MAX_SCRIPT_LINES: usize = 30;
pub const MAX_SCRIPT_TEXT_CHARS: usize = 200;

pub const SAPA_MAX_NAME_CHARS: usize = 60;
pub const SAPA_MAX_MESSAGE_CHARS: usize = 120;
pub const SAPA_RATE_LIMIT_SECS: i64 = 15;
pub const SAPA_FETCH_LIMIT: usize = 30;

pub const ALLOWED_EMOTES: &[(&str, &str)] = &[
    ("wave", "👋"),
    ("confetti", "🎉"),
    ("heart", "❤️"),
    ("smile", "😊"),
    ("clap", "👏"),
    ("party", "🥳"),
];

#[derive(Clone, Debug, Default, Deserialize, Serialize)]
pub struct QuestGreetingSubmitInput {
    #[serde(default)]
    pub guest_name: Option<String>,
    #[serde(default)]
    pub emote: Option<String>,
    #[serde(default)]
    pub message: Option<String>,
    #[serde(default)]
    pub website: Option<String>,
}

#[derive(Clone, Debug, Serialize)]
pub struct PublicQuestGreetingItem {
    pub id: i64,
    pub guest_name: String,
    pub emote: Option<String>,
    pub emote_char: Option<String>,
    pub message: Option<String>,
    pub created_at_label: String,
}

#[derive(Clone, Debug)]
pub struct SubmitGreetingOutcome {
    pub honeypot_dropped: bool,
    pub greeting: Option<PublicQuestGreetingItem>,
    pub message: String,
}

pub fn is_valid_audio_magic_bytes(ext: &str, bytes: &[u8]) -> bool {
    if bytes.len() < 12 {
        return false;
    }

    match ext {
        "mp3" => bytes.starts_with(b"ID3") || (bytes[0] == 0xFF && (bytes[1] & 0xE0) == 0xE0),
        "wav" => bytes.starts_with(b"RIFF") && &bytes[8..12] == b"WAVE",
        "ogg" => bytes.starts_with(b"OggS"),
        "m4a" => &bytes[4..8] == b"ftyp",
        _ => false,
    }
}

pub async fn public_audio_url(path: Option<&str>) -> Option<String> {
    let trimmed = path?.trim();
    if trimmed.is_empty() {
        return None;
    }
    if let Ok(disk) = storage::disk("public")
        && let Ok(url) = disk.url(trimmed).await
    {
        return Some(url);
    }
    Some(format!("/storage/{}", trimmed.trim_start_matches('/')))
}

pub async fn upload_greeting_audio(invitation: &mut Invitation, file: UploadedFile) -> laravel::Result<String> {
    let mut errors = InvalidInput::new();

    if file.size() == 0 {
        errors.add("audio", "File audio tidak boleh kosong.");
        return Err(errors.into());
    }
    if file.size() > MAX_GREETING_AUDIO_BYTES {
        errors.add("audio", "Ukuran maksimal audio sambutan adalah 5 MB.");
        return Err(errors.into());
    }

    let ext = file.extension().map(|e| e.to_ascii_lowercase()).unwrap_or_default();
    let ext_ok = matches!(ext.as_str(), "mp3" | "m4a" | "wav" | "ogg");
    let mime = file.content_type().map(|m| m.to_ascii_lowercase()).unwrap_or_default();
    let mime_ok = matches!(
        mime.as_str(),
        "audio/mpeg"
            | "audio/mp3"
            | "audio/mp4"
            | "audio/x-m4a"
            | "audio/m4a"
            | "audio/wav"
            | "audio/x-wav"
            | "audio/wave"
            | "audio/ogg"
            | "application/ogg"
            | "application/octet-stream"
    );

    if !ext_ok || !mime_ok {
        errors.add("audio", "Format audio hanya mendukung MP3, M4A, WAV, atau OGG.");
        return Err(errors.into());
    }

    let bytes = file.bytes().await?;
    if !is_valid_audio_magic_bytes(&ext, &bytes) {
        errors.add(
            "audio",
            "Isi file audio tidak valid atau tidak sesuai dengan format yang diizinkan.",
        );
        return Err(errors.into());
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
    let stored_path = format!("invitations/{}/quest/greeting-{}.{ext}", invitation.id, &digest[..24]);

    let disk = storage::disk("public")?;
    disk.put(&stored_path, Bytes::from(bytes)).await?;

    let old_path = invitation.quest_greeting_audio_path.clone();
    let path_opt = Some(stored_path.clone());
    update!(invitation {
        quest_greeting_audio_path: path_opt,
    })
    .await?;

    if let Some(prev) = old_path
        && prev != stored_path
    {
        let _ = disk.delete(&prev).await;
    }

    Ok(stored_path)
}

pub async fn delete_greeting_audio(invitation: &mut Invitation) -> laravel::Result<()> {
    let old_path = invitation.quest_greeting_audio_path.clone();
    update!(invitation {
        quest_greeting_audio_path: None::<String>,
    })
    .await?;

    if let Some(prev) = old_path
        && let Ok(disk) = storage::disk("public")
    {
        let _ = disk.delete(&prev).await;
    }

    Ok(())
}

pub async fn save_greeting_script(
    invitation: &mut Invitation,
    raw_lines: Vec<QuestGreetingLine>,
) -> laravel::Result<Vec<QuestGreetingLine>> {
    if raw_lines.len() > MAX_SCRIPT_LINES {
        let mut errors = InvalidInput::new();
        errors.add(
            "lines",
            format!("Maksimal {MAX_SCRIPT_LINES} baris teks sambutan karaoke."),
        );
        return Err(errors.into());
    }

    let mut errors = InvalidInput::new();
    let mut cleaned: Vec<QuestGreetingLine> = Vec::with_capacity(raw_lines.len());

    for (idx, line) in raw_lines.into_iter().enumerate() {
        let text = wish::sanitize_wish_text(Some(&line.text));
        if text.is_empty() {
            continue;
        }
        if text.chars().count() > MAX_SCRIPT_TEXT_CHARS {
            errors.add(
                format!("lines.{idx}.text"),
                format!("Teks baris #{} maksimal {MAX_SCRIPT_TEXT_CHARS} karakter.", idx + 1),
            );
            continue;
        }
        if line.end_ms <= line.start_ms {
            errors.add(
                format!("lines.{idx}.end_ms"),
                format!(
                    "Waktu selesai pada baris #{} harus lebih besar dari waktu mulai.",
                    idx + 1
                ),
            );
            continue;
        }
        cleaned.push(QuestGreetingLine {
            start_ms: line.start_ms,
            end_ms: line.end_ms,
            text,
        });
    }

    if !errors.is_empty() {
        return Err(errors.into());
    }

    cleaned.sort_by_key(|line| (line.start_ms, line.end_ms));

    let db_val = if cleaned.is_empty() {
        None
    } else {
        Some(db::Json(cleaned.clone()))
    };
    update!(invitation {
        quest_greeting_script: db_val,
    })
    .await?;

    Ok(cleaned)
}

pub fn emote_char_for(key: &str) -> Option<&'static str> {
    ALLOWED_EMOTES.iter().find(|(k, _)| *k == key).map(|(_, ch)| *ch)
}

pub fn normalize_emote(raw: Option<&str>) -> Option<String> {
    let trimmed = raw?.trim().to_ascii_lowercase();
    if trimmed.is_empty() {
        return None;
    }
    ALLOWED_EMOTES
        .iter()
        .find(|(k, _)| *k == trimmed)
        .map(|(k, _)| (*k).to_owned())
}

pub fn sapa_rate_limit_key(invitation_id: i64, ip: IpAddr) -> String {
    format!("quest-sapa:{invitation_id}:{ip}")
}

pub fn sapa_limit() -> Limit {
    Limit::per(1, SAPA_RATE_LIMIT_SECS.seconds())
}

pub fn to_public_greeting(row: &QuestGreeting) -> PublicQuestGreetingItem {
    let emote_char = row.emote.as_deref().and_then(emote_char_for).map(ToOwned::to_owned);

    PublicQuestGreetingItem {
        id: row.id,
        guest_name: row.guest_name.clone(),
        emote: row.emote.clone(),
        emote_char,
        message: row.message.clone(),
        created_at_label: invitation_service::format_timestamp_for_ui(row.created_at),
    }
}

pub async fn list_greetings_after(invitation_id: i64, after_id: i64) -> laravel::Result<Vec<PublicQuestGreetingItem>> {
    let rows = if after_id > 0 {
        QuestGreeting::query()
            .filter(QuestGreeting::invitation_id.eq(invitation_id) & QuestGreeting::id.gt(after_id))
            .order_by(QuestGreeting::id)
            .limit(SAPA_FETCH_LIMIT as u64)
            .get()
            .await?
    } else {
        let mut latest = QuestGreeting::query()
            .filter(QuestGreeting::invitation_id.eq(invitation_id))
            .order_by(QuestGreeting::id.desc())
            .limit(20)
            .get()
            .await?;
        latest.reverse();
        latest
    };

    Ok(rows.iter().map(to_public_greeting).collect())
}

pub async fn submit_greeting(
    invitation: &Invitation,
    input: &QuestGreetingSubmitInput,
    client_ip: Option<IpAddr>,
) -> laravel::Result<Result<SubmitGreetingOutcome, TooManyAttempts>> {
    let honeypot_hit = input
        .website
        .as_deref()
        .map(str::trim)
        .is_some_and(|val| !val.is_empty());
    if honeypot_hit {
        return Ok(Ok(SubmitGreetingOutcome {
            honeypot_dropped: true,
            greeting: None,
            message: "Sapaan berhasil dikirim!".to_owned(),
        }));
    }

    if let Some(ip) = client_ip
        && let Err(too_many) = rate_limit::check(&sapa_rate_limit_key(invitation.id, ip), sapa_limit()).await?
    {
        return Ok(Err(too_many));
    }

    let guest_name = wish::sanitize_wish_text(input.guest_name.as_deref())
        .replace('\n', " ")
        .trim()
        .to_owned();
    let raw_emote = input.emote.as_deref().map(str::trim).unwrap_or_default();
    let emote = normalize_emote(input.emote.as_deref());
    let message_clean = wish::sanitize_wish_text(input.message.as_deref())
        .replace('\n', " ")
        .trim()
        .to_owned();

    let mut errors = InvalidInput::new();

    if guest_name.is_empty() {
        errors.add("guest_name", "Nama tamu wajib diisi.");
    } else if guest_name.chars().count() > SAPA_MAX_NAME_CHARS {
        errors.add("guest_name", "Nama tamu maksimal 60 karakter.");
    } else if wish::contains_profanity(&guest_name) {
        errors.add("guest_name", "Nama mengandung kata yang tidak pantas.");
    }

    if !raw_emote.is_empty() && emote.is_none() {
        errors.add("emote", "Reaksi cepat tidak valid.");
    }

    if !message_clean.is_empty() {
        if message_clean.chars().count() > SAPA_MAX_MESSAGE_CHARS {
            errors.add("message", "Pesan sapaan maksimal 120 karakter.");
        } else if wish::contains_profanity(&message_clean) {
            errors.add("message", "Pesan sapaan mengandung kata yang tidak pantas.");
        }
    }

    if emote.is_none() && message_clean.is_empty() {
        errors.add("message", "Pilih reaksi cepat atau tuliskan pesan singkat.");
    }

    if !errors.is_empty() {
        return Err(errors.into());
    }

    if let Some(ip) = client_ip {
        rate_limit::hit(&sapa_rate_limit_key(invitation.id, ip), sapa_limit()).await?;
    }

    let message_opt = if message_clean.is_empty() {
        None
    } else {
        Some(message_clean)
    };
    let ip_str = client_ip.map(|ip| ip.to_string());

    let saved = create!(QuestGreeting {
        invitation_id: invitation.id,
        guest_name,
        emote,
        message: message_opt,
        ip_address: ip_str,
    })
    .await?;

    Ok(Ok(SubmitGreetingOutcome {
        honeypot_dropped: false,
        greeting: Some(to_public_greeting(&saved)),
        message: "Sapaan berhasil dikirim!".to_owned(),
    }))
}
