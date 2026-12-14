use std::io::Cursor;

use image::ImageFormat;
use image::imageops::FilterType;
use laravel::db;
use laravel::http::UploadedFile;
use laravel::model::{create, update};
use laravel::storage::{self, Bytes};
use laravel::validation::InvalidInput;
use serde::Serialize;

use crate::models::{GalleryPhoto, Invitation, User};
use crate::services::{invitation as invitation_service, subscription};

pub const MAX_RAW_BYTES: u64 = 5 * 1024 * 1024;
pub const MAX_OPTIMIZED_BYTES: usize = 1_048_576;
pub const MAX_DIMENSION: u32 = 1920;

#[derive(Clone, Debug, Serialize)]
pub struct GalleryQuotaSummary {
    pub used: i64,
    pub limit: i32,
    pub remaining: i64,
    pub is_unlimited: bool,
    pub limit_reached: bool,
    pub tier_name: String,
}

pub async fn quota_summary(user: &User, invitation: &Invitation) -> laravel::Result<GalleryQuotaSummary> {
    let tier = subscription::resolve_tier(user).await?;
    let total = GalleryPhoto::query()
        .filter(GalleryPhoto::invitation_id.eq(invitation.id))
        .count()
        .await?;
    let used = i64::try_from(total).unwrap_or(i64::MAX);
    let limit = tier.max_gallery_photos;
    let is_unlimited = limit == -1;
    let remaining = if is_unlimited {
        -1
    } else {
        (i64::from(limit) - used).max(0)
    };

    Ok(GalleryQuotaSummary {
        used,
        limit,
        remaining,
        is_unlimited,
        limit_reached: !is_unlimited && used >= i64::from(limit),
        tier_name: tier.name,
    })
}

pub async fn public_photo_url(photo_path: &str) -> String {
    if let Ok(disk) = storage::disk("public")
        && let Ok(url) = disk.url(photo_path).await
    {
        return url;
    }

    format!("/storage/{}", photo_path.trim_start_matches('/'))
}

pub async fn upload_photos(
    user: &User,
    invitation: &Invitation,
    files: Vec<UploadedFile>,
) -> laravel::Result<Vec<GalleryPhoto>> {
    if files.is_empty() {
        return Ok(Vec::new());
    }

    let mut errors = InvalidInput::new();

    for (idx, file) in files.iter().enumerate() {
        let field = format!("photoUploads.{idx}");
        if file.size() > MAX_RAW_BYTES {
            errors.add(&field, "Ukuran maksimal tiap file mentah adalah 5 MB.");
            continue;
        }

        let ext_ok = matches!(
            file.extension().map(|e| e.to_ascii_lowercase()).as_deref(),
            Some("jpg" | "jpeg" | "png" | "webp")
        );
        let mime_ok = matches!(
            file.content_type().map(|m| m.to_ascii_lowercase()).as_deref(),
            Some("image/jpeg" | "image/png" | "image/webp")
        );

        if !ext_ok || !mime_ok {
            errors.add(&field, "Format foto hanya mendukung JPEG, PNG, atau WebP.");
        }
    }

    if !errors.is_empty() {
        return Err(errors.into());
    }

    let quota = quota_summary(user, invitation).await?;
    let upload_count = files.len() as i64;
    if !quota.is_unlimited && (quota.used + upload_count) > i64::from(quota.limit) {
        let msg = if quota.remaining == 0 {
            format!(
                "Kuota galeri foto untuk paket {} ({} foto) sudah penuh. Hapus foto yang ada atau upgrade paket langganan Anda.",
                quota.tier_name, quota.limit
            )
        } else {
            format!(
                "Jumlah foto melebihi sisa kuota paket {} (tersisa {} dari {} slot foto).",
                quota.tier_name, quota.remaining, quota.limit
            )
        };
        let mut q_err = InvalidInput::new();
        q_err.add("photoUploads", msg);
        return Err(q_err.into());
    }

    let public_disk = storage::disk("public")?;
    let mut stored_paths: Vec<String> = Vec::with_capacity(files.len());

    for file in files {
        let raw_bytes = file.bytes().await?;
        let webp_bytes = match tokio::task::spawn_blocking(move || encode_webp_under_limit(&raw_bytes)).await {
            Ok(Ok(bytes)) => bytes,
            Ok(Err(msg)) => {
                cleanup_stored_paths(&public_disk, &stored_paths).await;
                let mut err = InvalidInput::new();
                err.add("photoUploads", format!("Gagal memproses gambar ke WebP: {msg}"));
                return Err(err.into());
            }
            Err(join_err) => {
                cleanup_stored_paths(&public_disk, &stored_paths).await;
                return Err(laravel::Error::msg(format!("Image task error: {join_err}")));
            }
        };

        let storage_path = format!("invitations/{}/gallery/{}.webp", invitation.id, laravel::str::uuid());

        if let Err(put_err) = public_disk.put(&storage_path, Bytes::from(webp_bytes)).await {
            cleanup_stored_paths(&public_disk, &stored_paths).await;
            return Err(put_err);
        }

        stored_paths.push(storage_path);
    }

    let invitation_id = invitation.id;
    let tx_result = db::transaction(async |_| {
        let existing = invitation_service::load_ordered_gallery_photos(invitation_id).await?;
        let next_order = existing.iter().map(|p| p.sort_order).max().map_or(0, |m| m + 1);

        let mut created = Vec::with_capacity(stored_paths.len());
        for (offset, path) in stored_paths.iter().enumerate() {
            let photo = create!(GalleryPhoto {
                invitation_id: invitation_id,
                photo_path: path.as_str(),
                caption: None,
                sort_order: next_order + offset as i32,
            })
            .await?;
            created.push(photo);
        }

        if let Some(mut inv) = Invitation::find(invitation_id).await? {
            let now = laravel::now().timestamp();
            update!(inv {
                last_autosaved_at: Some(now),
            })
            .await?;
        }

        Ok(created)
    })
    .await;

    if tx_result.is_err() {
        cleanup_stored_paths(&public_disk, &stored_paths).await;
    }

    tx_result
}

pub async fn reorder_photos(invitation: &Invitation, ordered_ids: &[i64]) -> laravel::Result<Vec<GalleryPhoto>> {
    let existing = invitation_service::load_ordered_gallery_photos(invitation.id).await?;
    let valid_ids: Vec<i64> = existing.iter().map(|p| p.id).collect();

    let mut seen = Vec::new();
    for id in ordered_ids {
        if valid_ids.contains(id) && !seen.contains(id) {
            seen.push(*id);
        }
    }
    for id in &valid_ids {
        if !seen.contains(id) {
            seen.push(*id);
        }
    }

    let invitation_id = invitation.id;
    db::transaction(async |_| {
        for (position, photo_id) in seen.iter().enumerate() {
            if let Some(mut photo) = GalleryPhoto::query()
                .filter(GalleryPhoto::id.eq(*photo_id) & GalleryPhoto::invitation_id.eq(invitation_id))
                .first()
                .await?
            {
                update!(photo {
                    sort_order: position as i32,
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

        invitation_service::load_ordered_gallery_photos(invitation_id).await
    })
    .await
}

pub async fn update_caption(photo: &mut GalleryPhoto, caption: Option<&str>) -> laravel::Result<GalleryPhoto> {
    let cleaned = caption.unwrap_or_default().trim().to_owned();
    if cleaned.chars().count() > 255 {
        let mut errors = InvalidInput::new();
        errors.add("caption", "Keterangan foto maksimal 255 karakter.");
        return Err(errors.into());
    }

    let next_caption = if cleaned.is_empty() { None } else { Some(cleaned) };

    update!(photo { caption: next_caption }).await?;

    if let Some(mut inv) = Invitation::find(photo.invitation_id).await? {
        let now = laravel::now().timestamp();
        update!(inv {
            last_autosaved_at: Some(now),
        })
        .await?;
    }

    GalleryPhoto::find_or_fail(photo.id).await
}

pub async fn delete_photo(photo: GalleryPhoto) -> laravel::Result<()> {
    let invitation_id = photo.invitation_id;

    db::transaction(async |_| {
        photo.delete().await?;

        let remaining = invitation_service::load_ordered_gallery_photos(invitation_id).await?;
        for (index, mut item) in remaining.into_iter().enumerate() {
            if item.sort_order != index as i32 {
                update!(item {
                    sort_order: index as i32,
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

        Ok(())
    })
    .await
}

pub fn encode_webp_under_limit(raw_bytes: &[u8]) -> Result<Vec<u8>, String> {
    let format = image::guess_format(raw_bytes).map_err(|_| "Isi file bukan gambar yang valid.".to_owned())?;

    if !matches!(format, ImageFormat::Jpeg | ImageFormat::Png | ImageFormat::WebP) {
        return Err("Tipe gambar tidak didukung untuk konversi WebP.".to_owned());
    }

    let decoded =
        image::load_from_memory_with_format(raw_bytes, format).map_err(|err| format!("Gagal membaca gambar: {err}"))?;

    let mut working = if decoded.width() > MAX_DIMENSION || decoded.height() > MAX_DIMENSION {
        decoded.resize(MAX_DIMENSION, MAX_DIMENSION, FilterType::Triangle)
    } else {
        decoded
    };

    let mut best: Option<Vec<u8>> = None;
    for scale in [1.0_f64, 0.78, 0.60, 0.45, 0.32, 0.22] {
        let candidate = if scale < 1.0 {
            let next_w = ((f64::from(working.width()) * scale).round() as u32).max(1);
            let next_h = ((f64::from(working.height()) * scale).round() as u32).max(1);
            working.resize_exact(next_w, next_h, FilterType::Triangle)
        } else {
            working.clone()
        };

        let mut cursor = Cursor::new(Vec::new());
        candidate
            .write_to(&mut cursor, ImageFormat::WebP)
            .map_err(|err| format!("Gagal mengkodekan gambar ke WebP: {err}"))?;

        let encoded = cursor.into_inner();
        if encoded.len() <= MAX_OPTIMIZED_BYTES {
            return Ok(encoded);
        }

        if best.as_ref().is_none_or(|b| encoded.len() < b.len()) {
            best = Some(encoded);
        }

        if scale < 0.3 {
            working = candidate;
        }
    }

    Ok(best.unwrap_or_default())
}

async fn cleanup_stored_paths(disk: &storage::Disk, paths: &[String]) {
    for path in paths {
        let _ = disk.delete(path).await;
    }
}
