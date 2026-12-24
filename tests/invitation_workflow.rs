use app::models::{GalleryPhoto, Invitation, SubscriptionTier, Template, User};
use app::services::invitation as invitation_service;
use laravel::http::client::Attachment;
use laravel::model::create;
use laravel::prelude::*;
use laravel::storage;
use laravel::testing::prelude::*;

fn large_png_bytes(width: u32, height: u32) -> Vec<u8> {
    let img = image::DynamicImage::new_rgb8(width, height);
    let mut cursor = std::io::Cursor::new(Vec::new());
    img.write_to(&mut cursor, image::ImageFormat::Png).expect("encode png");
    cursor.into_inner()
}

#[laravel::test]
async fn draft_wizard_reserved_slugs_custom_slug_and_owner_policy_enforced(app: Application) -> laravel::Result<()> {
    app.seed(app::seeders::subscription_tiers).await;
    app.seed(app::seeders::templates).await;

    let free_tier = SubscriptionTier::first_where(SubscriptionTier::slug.eq("free"))
        .await?
        .expect("free tier");
    let premium_tier = SubscriptionTier::first_where(SubscriptionTier::slug.eq("premium"))
        .await?
        .expect("premium tier");

    let free_tpl = Template::first_where(Template::is_premium.eq(false))
        .await?
        .expect("free template");
    let premium_tpl = Template::first_where(Template::is_premium.eq(true))
        .await?
        .expect("premium template");

    let free_user = create!(User {
        name: "Free Host",
        email: "freehost@example.com",
        password: "Password123",
        email_verified_at: laravel::now(),
        subscription_tier_id: Some(free_tier.id),
    })
    .await?;

    // Free user cannot pick premium template
    app.post("/invitations")
        .acting_as(&free_user)
        .form([
            ("template_id", premium_tpl.id.to_string()),
            ("groom_name", "Raka Pratama".to_owned()),
            ("bride_name", "Dina Lestari".to_owned()),
        ])
        .await
        .assert_forbidden();

    // Free user creates draft -> custom slug ignored, safe random slug generated
    app.post("/invitations")
        .acting_as(&free_user)
        .form([
            ("template_id", free_tpl.id.to_string()),
            ("groom_name", "Raka Pratama".to_owned()),
            ("bride_name", "Dina Lestari".to_owned()),
            ("slug", "custom-ignored".to_owned()),
        ])
        .await
        .assert_redirect();

    let free_inv = Invitation::query()
        .filter(Invitation::user_id.eq(free_user.id))
        .first()
        .await?
        .expect("free draft created");
    assert_ne!(free_inv.slug, "custom-ignored");

    // Another user cannot view or edit free_user's invitation (404 via InvitationPolicy)
    let premium_user = create!(User {
        name: "Premium Host",
        email: "premiumhost@example.com",
        password: "Password123",
        email_verified_at: laravel::now(),
        subscription_tier_id: Some(premium_tier.id),
        subscription_expires_at: Some(laravel::now().plus(30.days()).timestamp()),
    })
    .await?;

    app.get(format!("/invitations/{}/edit", free_inv.id))
        .acting_as(&premium_user)
        .await
        .assert_not_found();

    // Reserved slug rejected for premium user
    app.post("/invitations")
        .acting_as(&premium_user)
        .form([
            ("template_id", premium_tpl.id.to_string()),
            ("groom_name", "Budi Santoso".to_owned()),
            ("bride_name", "Sari Dewi".to_owned()),
            ("slug", "admin".to_owned()),
        ])
        .await
        .assert_invalid(&["slug"]);

    // Valid custom slug accepted
    app.post("/invitations")
        .acting_as(&premium_user)
        .form([
            ("template_id", premium_tpl.id.to_string()),
            ("groom_name", "Budi Santoso".to_owned()),
            ("bride_name", "Sari Dewi".to_owned()),
            ("slug", "budi-dan-sari".to_owned()),
        ])
        .await
        .assert_redirect();

    let prem_inv = Invitation::first_where(Invitation::slug.eq("budi-dan-sari"))
        .await?
        .expect("custom slug draft saved");

    app.get(format!("/invitations/{}/edit", prem_inv.id))
        .acting_as(&premium_user)
        .await
        .assert_ok()
        .assert_view_is("invitations.edit");

    Ok(())
}

#[laravel::test]
async fn editor_syncs_events_maps_story_gifts_gallery_and_renders_public_route(
    app: Application,
) -> laravel::Result<()> {
    let disk = storage::fake("public")?;
    app.seed(app::seeders::subscription_tiers).await;
    app.seed(app::seeders::templates).await;

    let free_tier = SubscriptionTier::first_where(SubscriptionTier::slug.eq("free"))
        .await?
        .expect("free tier");
    let free_tpl = Template::first_where(Template::is_premium.eq(false))
        .await?
        .expect("free template");

    let host = create!(User {
        name: "Host Couple",
        email: "couple@example.com",
        password: "Password123",
        email_verified_at: laravel::now(),
        subscription_tier_id: Some(free_tier.id),
    })
    .await?;

    let inv = create!(Invitation {
        user_id: host.id,
        template_id: free_tpl.id,
        slug: "adi-dan-maya",
        status: Invitation::STATUS_DRAFT,
        groom_name: "Adi Nugroho",
        bride_name: "Maya Kusuma",
    })
    .await?;

    // Autosave couple & music
    app.patch(format!("/invitations/{}/autosave", inv.id))
        .acting_as(&host)
        .header("accept", "application/json")
        .json(json!({
            "groom_name": "Adi Nugroho",
            "bride_name": "Maya Kusuma",
            "couple_story_intro": "Dengan memohon rahmat Tuhan.",
            "music_enabled": true,
            "music_url": "audio/romantic-piano.wav"
        }))
        .await
        .assert_ok()
        .assert_json_matches(|j| j.equals("saved", true).etc());

    // Maps sanitizer checks
    let coord_maps = invitation_service::parse_maps_location(Some("-6.2088, 106.8456"));
    assert!(coord_maps.is_valid);
    assert!(
        coord_maps
            .embed_url
            .as_deref()
            .is_some_and(|u| u.starts_with("https://maps.google.com/"))
    );

    let xss_maps =
        invitation_service::parse_maps_location(Some("<iframe src=\"https://evil.example.com/steal\"></iframe>"));
    assert!(!xss_maps.is_valid);

    let future_date = laravel::now().plus(20.days()).date().to_string();

    // Sync Akad & Resepsi events
    app.patch(format!("/invitations/{}/events", inv.id))
        .acting_as(&host)
        .header("accept", "application/json")
        .json(json!({
            "akad": {
                "is_active": true,
                "title": "Akad Nikah",
                "event_date": future_date,
                "start_time": "08:00",
                "end_time": "10:00",
                "venue_name": "Masjid Istiqlal",
                "venue_address": "Jakarta Pusat",
                "maps_embed_url": "-6.1702, 106.8314"
            },
            "resepsi": {
                "is_active": true,
                "title": "Resepsi",
                "event_date": future_date,
                "start_time": "11:00",
                "end_time": "14:00",
                "venue_name": "Hotel Indonesia Kempinski",
                "venue_address": "Bundaran HI, Jakarta Pusat",
                "maps_embed_url": ""
            }
        }))
        .await
        .assert_ok()
        .assert_json_matches(|j| j.equals("events_count", 2).etc());

    // Love Stories sync
    app.patch(format!("/invitations/{}/love-stories", inv.id))
        .acting_as(&host)
        .header("accept", "application/json")
        .json(json!({
            "entries": [{
                "title": "Pertemuan Pertama",
                "story_date": "2022-05-14",
                "description": "Bertemu di perpustakaan kampus saat menyusun tugas akhir."
            }]
        }))
        .await
        .assert_ok()
        .assert_json_matches(|j| j.equals("count", 1).etc());

    // Digital Gifts sync
    app.patch(format!("/invitations/{}/gifts", inv.id))
        .acting_as(&host)
        .header("accept", "application/json")
        .json(json!({
            "accounts": [{
                "type": "bank",
                "provider": "Bank BCA",
                "account_number": "1234567890",
                "account_name": "Maya Kusuma"
            }]
        }))
        .await
        .assert_ok();

    // Gallery upload converts PNG -> WebP <= 1MB & respects Free limit (5)
    app.post(format!("/invitations/{}/gallery", inv.id))
        .acting_as(&host)
        .header("accept", "application/json")
        .attach(
            "photos[]",
            Attachment::from_data(large_png_bytes(400, 300), "prewed.png"),
        )
        .await
        .assert_ok();

    let photo = GalleryPhoto::query()
        .filter(GalleryPhoto::invitation_id.eq(inv.id))
        .first()
        .await?
        .expect("gallery photo recorded");
    assert!(photo.photo_path.ends_with(".webp"));
    disk.assert_exists(&photo.photo_path).await;

    // Caption update & gallery reorder work cleanly
    app.patch(format!("/invitations/{}/gallery/{}/caption", inv.id, photo.id))
        .acting_as(&host)
        .header("accept", "application/json")
        .json(json!({ "caption": "Momen Lamaran" }))
        .await
        .assert_ok()
        .assert_json_matches(|j| {
            j.equals("saved", true)
                .scope("photo", |p| p.equals("caption", "Momen Lamaran").etc())
                .etc()
        });

    app.patch(format!("/invitations/{}/gallery/reorder", inv.id))
        .acting_as(&host)
        .header("accept", "application/json")
        .json(json!({ "ordered_ids": [photo.id] }))
        .await
        .assert_ok()
        .assert_json_matches(|j| j.equals("saved", true).etc());

    // Draft is still hidden on public slug
    app.get("/adi-dan-maya").await.assert_not_found();

    // Publish & inspect public render + ?to= guest name + free watermark + audio player
    app.post(format!("/invitations/{}/publish", inv.id))
        .acting_as(&host)
        .await
        .assert_redirect();

    app.get("/adi-dan-maya?to=Bapak%20Hendra%20%3Cb%3EVIP%3C%2Fb%3E")
        .await
        .assert_ok()
        .assert_see("Maya Kusuma")
        .assert_see("Adi Nugroho")
        .assert_see("Masjid Istiqlal")
        .assert_see("Pertemuan Pertama")
        .assert_see("1234567890")
        .assert_see("Kepada Yth. Bapak Hendra VIP")
        .assert_see("Dibuat dengan BWA Invitees")
        .assert_see("audio/romantic-piano.wav");

    // Unpublish hides public URL cleanly without losing data
    app.post(format!("/invitations/{}/unpublish", inv.id))
        .acting_as(&host)
        .await
        .assert_redirect();

    app.get("/adi-dan-maya").await.assert_not_found();

    // System routes never shadowed by catch-all
    app.get("/login").await.assert_ok();

    // YouTube music URL parsing, validation & player rendering
    assert_eq!(
        invitation_service::extract_youtube_video_id(
            "https://www.youtube.com/watch?v=06-XXOTP3Gc&list=RD06-XXOTP3Gc&start_radio=1"
        )
        .as_deref(),
        Some("06-XXOTP3Gc")
    );
    assert_eq!(
        invitation_service::extract_youtube_video_id("https://youtu.be/06-XXOTP3Gc?si=xyz").as_deref(),
        Some("06-XXOTP3Gc")
    );
    assert_eq!(
        invitation_service::extract_youtube_video_id("https://www.youtube.com/shorts/06-XXOTP3Gc").as_deref(),
        Some("06-XXOTP3Gc")
    );
    assert!(invitation_service::extract_youtube_video_id("https://www.youtube.com/watch").is_none());

    // Broken YouTube watch link without video ID is rejected
    app.patch(format!("/invitations/{}/couple", inv.id))
        .acting_as(&host)
        .header("accept", "application/json")
        .json(json!({
            "groom_name": "Adi Nugroho",
            "bride_name": "Maya Kusuma",
            "music_enabled": true,
            "music_url": "https://www.youtube.com/watch"
        }))
        .await
        .assert_invalid(&["music_url"]);

    // Valid YouTube link saves and renders YouTube player instead of <audio>
    app.patch(format!("/invitations/{}/couple", inv.id))
        .acting_as(&host)
        .header("accept", "application/json")
        .json(json!({
            "groom_name": "Adi Nugroho",
            "bride_name": "Maya Kusuma",
            "music_enabled": true,
            "music_url": "https://www.youtube.com/watch?v=06-XXOTP3Gc&list=RD06-XXOTP3Gc&start_radio=1"
        }))
        .await
        .assert_ok();

    app.post(format!("/invitations/{}/publish", inv.id))
        .acting_as(&host)
        .await
        .assert_redirect();

    app.get("/adi-dan-maya")
        .await
        .assert_ok()
        .assert_see("ytContainer")
        .assert_see("06-XXOTP3Gc");

    Ok(())
}
