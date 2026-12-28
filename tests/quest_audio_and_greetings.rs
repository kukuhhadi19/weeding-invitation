use app::models::{Invitation, Template, User, Wish};
use app::services::{quest, wish};
use laravel::http::client::Attachment;
use laravel::model::create;
use laravel::storage;
use laravel::testing::prelude::*;

fn fake_mp3_bytes() -> Vec<u8> {
    let mut bytes = b"ID3\x03\x00\x00\x00\x00\x00\x00".to_vec();
    bytes.extend_from_slice(&[0u8; 64]);
    bytes
}

fn fake_wav_bytes() -> Vec<u8> {
    let mut bytes = b"RIFF\x24\x00\x00\x00WAVEfmt ".to_vec();
    bytes.extend_from_slice(&[0u8; 48]);
    bytes
}

#[test]
fn quest_audio_magic_bytes_validation() {
    assert!(quest::is_valid_audio_magic_bytes("mp3", &fake_mp3_bytes()));
    assert!(quest::is_valid_audio_magic_bytes("wav", &fake_wav_bytes()));
    assert!(quest::is_valid_audio_magic_bytes(
        "ogg",
        b"OggS\x00\x02\x00\x00\x00\x00\x00\x00\x00\x00"
    ));
    assert!(quest::is_valid_audio_magic_bytes(
        "m4a",
        b"\x00\x00\x00\x18ftypM4A \x00\x00"
    ));
    assert!(!quest::is_valid_audio_magic_bytes(
        "mp3",
        b"\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR"
    ));
    assert!(!quest::is_valid_audio_magic_bytes("mp3", b"<html>not audio</html>"));
    assert!(!quest::is_valid_audio_magic_bytes("exe", &fake_mp3_bytes()));
}

#[laravel::test]
async fn quest_greeting_audio_script_idor_and_cleanup(app: Application) -> laravel::Result<()> {
    let disk = storage::fake("public")?;
    app.seed(app::seeders::templates).await;

    let owner = User::factory().create().await?;
    let intruder = User::factory().create().await?;
    let quest_tpl = Template::first_where(Template::slug.eq("kampung-bahagia-quest"))
        .await?
        .expect("kampung-bahagia-quest seeded");

    let inv = create!(Invitation {
        user_id: owner.id,
        template_id: quest_tpl.id,
        slug: "quest-greeting-demo",
        status: Invitation::STATUS_PUBLISHED,
        groom_name: "Arif",
        bride_name: "Nadia",
        music_enabled: false,
        wishes_auto_approve: true,
        published_at: laravel::now(),
    })
    .await?;

    // Without uploaded audio, interlude is omitted
    app.get("/quest-greeting-demo")
        .await
        .assert_ok()
        .assert_dont_see("data-quest-greeting");

    // Reject spoofed file masquerading as mp3
    app.post(format!("/invitations/{}/quest/greeting-audio", inv.id))
        .acting_as(&owner)
        .header("accept", "application/json")
        .attach(
            "audio",
            Attachment::from_data(b"\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR".to_vec(), "fake.mp3"),
        )
        .await
        .assert_invalid(&["audio"]);

    // Upload valid MP3
    app.post(format!("/invitations/{}/quest/greeting-audio", inv.id))
        .acting_as(&owner)
        .header("accept", "application/json")
        .attach("audio", Attachment::from_data(fake_mp3_bytes(), "greeting.mp3"))
        .await
        .assert_ok();

    let first_path = Invitation::find_or_fail(inv.id)
        .await?
        .quest_greeting_audio_path
        .expect("greeting audio path saved");
    disk.assert_exists(&first_path).await;

    // Replacing audio deletes the old file
    app.post(format!("/invitations/{}/quest/greeting-audio", inv.id))
        .acting_as(&owner)
        .header("accept", "application/json")
        .attach("audio", Attachment::from_data(fake_wav_bytes(), "greeting2.wav"))
        .await
        .assert_ok();

    let second_path = Invitation::find_or_fail(inv.id)
        .await?
        .quest_greeting_audio_path
        .expect("replacement path saved");
    assert_ne!(first_path, second_path);
    disk.assert_missing(&first_path).await;
    disk.assert_exists(&second_path).await;

    // IDOR guard: intruder cannot modify script
    app.patch(format!("/invitations/{}/quest/greeting-script", inv.id))
        .acting_as(&intruder)
        .header("accept", "application/json")
        .json(json!({
            "lines": [{ "start_ms": 0, "end_ms": 3000, "text": "Hack" }]
        }))
        .await
        .assert_not_found();

    // Script rejects invalid timing (end_ms <= start_ms)
    app.patch(format!("/invitations/{}/quest/greeting-script", inv.id))
        .acting_as(&owner)
        .header("accept", "application/json")
        .json(json!({
            "lines": [{ "start_ms": 3000, "end_ms": 1000, "text": "Terbalik" }]
        }))
        .await
        .assert_invalid(&["lines.0.end_ms"]);

    // Valid script strips HTML tags & persists
    app.patch(format!("/invitations/{}/quest/greeting-script", inv.id))
        .acting_as(&owner)
        .header("accept", "application/json")
        .json(json!({
            "lines": [
                { "start_ms": 0, "end_ms": 4000, "text": "Assalamu'alaikum <script>alert(1)</script> sahabat!" },
                { "start_ms": 4000, "end_ms": 8000, "text": "Mari rayakan hari bahagia kami." }
            ]
        }))
        .await
        .assert_ok();

    // Public render now displays interlude with sanitized script
    app.get("/quest-greeting-demo")
        .await
        .assert_ok()
        .assert_see("data-quest-greeting")
        .assert_see("Lewati sambutan")
        .assert_see("Mari rayakan hari bahagia kami.")
        .assert_dont_see("<script>alert(1)</script>");

    // Deleting invitation cleans up stored audio via Hooks::deleting
    let fresh_inv = Invitation::find_or_fail(inv.id).await?;
    fresh_inv.delete().await?;
    disk.assert_missing(&second_path).await;

    Ok(())
}

#[laravel::test]
async fn quest_sapa_tamu_validation_honeypot_rate_limit_and_polling(app: Application) -> laravel::Result<()> {
    app.seed(app::seeders::templates).await;
    let owner = User::factory().create().await?;
    let quest_tpl = Template::first_where(Template::slug.eq("kampung-bahagia-quest"))
        .await?
        .expect("kampung-bahagia-quest seeded");

    create!(Invitation {
        user_id: owner.id,
        template_id: quest_tpl.id,
        slug: "quest-sapa-demo",
        status: Invitation::STATUS_PUBLISHED,
        groom_name: "Arif",
        bride_name: "Nadia",
        music_enabled: false,
        wishes_auto_approve: true,
        published_at: laravel::now(),
    })
    .await?;

    // Public Quest HTML includes Sapa Tamu button and popup
    app.get("/quest-sapa-demo")
        .await
        .assert_ok()
        .assert_see("data-quest-sapa-btn")
        .assert_see("data-quest-sapa-popup")
        .assert_see("REAKSI CEPAT");

    // Reject empty emote + message
    app.post("/quest-sapa-demo/quest/greetings")
        .header("accept", "application/json")
        .json(json!({ "guest_name": "Budi", "emote": "", "message": "" }))
        .await
        .assert_invalid(&["message"]);

    // Reject invalid emote
    app.post("/quest-sapa-demo/quest/greetings")
        .header("accept", "application/json")
        .json(json!({ "guest_name": "Budi", "emote": "evil_emote", "message": "Halo" }))
        .await
        .assert_invalid(&["emote"]);

    // Reject > 120 chars
    let too_long = "a".repeat(121);
    app.post("/quest-sapa-demo/quest/greetings")
        .header("accept", "application/json")
        .json(json!({ "guest_name": "Budi", "emote": "wave", "message": too_long }))
        .await
        .assert_invalid(&["message"]);

    // Honeypot drops silently with 200 OK and stores nothing
    app.post("/quest-sapa-demo/quest/greetings")
        .header("accept", "application/json")
        .json(json!({ "guest_name": "Bot", "emote": "wave", "message": "spam", "website": "http://bot.example" }))
        .await
        .assert_ok();

    app.get("/quest-sapa-demo/quest/greetings")
        .await
        .assert_ok()
        .assert_dont_see("Bot");

    // Valid submit succeeds with 201 Created and strips HTML tags
    let created = app
        .post("/quest-sapa-demo/quest/greetings")
        .header("accept", "application/json")
        .json(json!({
            "guest_name": "Siti",
            "emote": "confetti",
            "message": "Selamat <script>alert(1)</script> berbahagia!"
        }))
        .await;
    created.assert_created();

    let created_json: serde_json::Value = serde_json::from_str(&created.text()).expect("valid json");
    let first_id = created_json["greeting"]["id"].as_i64().expect("greeting id");

    // Immediate second submit from same IP is rate limited (429)
    app.post("/quest-sapa-demo/quest/greetings")
        .header("accept", "application/json")
        .json(json!({ "guest_name": "Siti", "emote": "heart", "message": "Lagi!" }))
        .await
        .assert_status(429);

    // Polling returns first item, after_id returns empty
    app.get("/quest-sapa-demo/quest/greetings")
        .await
        .assert_ok()
        .assert_see("Siti")
        .assert_see("confetti")
        .assert_dont_see("<script>alert(1)</script>");

    app.get(format!("/quest-sapa-demo/quest/greetings?after_id={first_id}"))
        .await
        .assert_ok()
        .assert_dont_see("Siti");

    Ok(())
}

fn fake_webm_bytes() -> Vec<u8> {
    let mut bytes = vec![0x1A, 0x45, 0xDF, 0xA3, 0x9F, 0x42, 0x86, 0x81, 0x01, 0x42, 0xF7, 0x81];
    bytes.extend_from_slice(&[0u8; 64]);
    bytes
}

#[test]
fn voice_note_magic_bytes_and_stickers_whitelist() {
    assert!(wish::is_valid_voice_note_magic_bytes("webm", &fake_webm_bytes()));
    assert!(wish::is_valid_voice_note_magic_bytes(
        "ogg",
        b"OggS\x00\x02\x00\x00\x00\x00\x00\x00\x00\x00"
    ));
    assert!(wish::is_valid_voice_note_magic_bytes("mp3", &fake_mp3_bytes()));
    assert!(wish::is_valid_voice_note_magic_bytes("wav", &fake_wav_bytes()));
    assert!(wish::is_valid_voice_note_magic_bytes(
        "m4a",
        b"\x00\x00\x00\x18ftypM4A \x00\x00"
    ));
    assert!(!wish::is_valid_voice_note_magic_bytes(
        "webm",
        b"\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR"
    ));

    assert_eq!(
        wish::sticker_url_for("sakinah").as_deref(),
        Some("/images/stickers/sakinah.svg")
    );
    assert_eq!(wish::sticker_url_for("https://evil.example/x.gif"), None);
    for (key, _) in wish::ALLOWED_STICKERS {
        let p = format!("public/images/stickers/{key}.svg");
        assert!(std::path::Path::new(&p).exists(), "missing sticker asset: {p}");
    }
}

#[laravel::test]
async fn quest_wish_stickers_voice_note_upload_and_cleanup(app: Application) -> laravel::Result<()> {
    let disk = storage::fake("public")?;
    app.seed(app::seeders::templates).await;

    let owner = User::factory().create().await?;
    let quest_tpl = Template::first_where(Template::slug.eq("kampung-bahagia-quest"))
        .await?
        .expect("kampung-bahagia-quest seeded");

    let inv = create!(Invitation {
        user_id: owner.id,
        template_id: quest_tpl.id,
        slug: "quest-vn-demo",
        status: Invitation::STATUS_PUBLISHED,
        groom_name: "Arif",
        bride_name: "Nadia",
        music_enabled: false,
        wishes_auto_approve: true,
        published_at: laravel::now(),
    })
    .await?;

    // Public Quest view includes sticker picker and voice-note recorder
    app.get("/quest-vn-demo")
        .await
        .assert_ok()
        .assert_see("data-wish-voice-recorder")
        .assert_see("data-wish-sticker");

    // Reject illegal sticker_key
    app.post("/quest-vn-demo/wishes")
        .header("accept", "application/json")
        .json(json!({
            "guest_name": "Rina",
            "attendance": "hadir",
            "message": "Selamat ya!",
            "sticker_key": "evil_external_url"
        }))
        .await
        .assert_invalid(&["sticker_key"]);

    // Reject spoofed file masquerading as webm
    app.post("/quest-vn-demo/wishes/voice-note")
        .header("accept", "application/json")
        .form([
            ("guest_name", "Rina"),
            ("attendance", "hadir"),
            ("message", "Doa terbaik"),
            ("sticker_key", "sakinah"),
            ("duration_sec", "12"),
        ])
        .attach(
            "voice_note",
            Attachment::from_data(b"\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR".to_vec(), "spoof.webm"),
        )
        .await
        .assert_invalid(&["voice_note"]);

    // Reject duration > 60 seconds
    app.post("/quest-vn-demo/wishes/voice-note")
        .header("accept", "application/json")
        .form([
            ("guest_name", "Rina"),
            ("attendance", "hadir"),
            ("message", "Terlalu panjang"),
            ("duration_sec", "90"),
        ])
        .attach("voice_note", Attachment::from_data(fake_webm_bytes(), "long.webm"))
        .await
        .assert_invalid(&["duration_sec"]);

    // Valid WebM voice-note + sticker succeeds
    let created = app
        .post("/quest-vn-demo/wishes/voice-note")
        .header("accept", "application/json")
        .form([
            ("guest_name", "Rina"),
            ("attendance", "hadir"),
            ("message", "Bahagia selalu!"),
            ("sticker_key", "sakinah"),
            ("duration_sec", "15"),
        ])
        .attach("voice_note", Attachment::from_data(fake_webm_bytes(), "doa.webm"))
        .await;
    created.assert_created();

    let payload: serde_json::Value = serde_json::from_str(&created.text()).expect("json");
    assert_eq!(payload["wish"]["sticker_key"], "sakinah");
    assert_eq!(payload["wish"]["sticker_url"], "/images/stickers/sakinah.svg");
    assert_eq!(payload["wish"]["voice_note_duration_sec"], 15);
    let first_wish_id = payload["wish"]["id"].as_i64().expect("wish id");

    let first_vn_path = Wish::find_or_fail(first_wish_id)
        .await?
        .voice_note_path
        .expect("voice note saved");
    disk.assert_exists(&first_vn_path).await;

    // Deleting individual wish removes voice_note file from storage
    wish::delete_wish(&inv, first_wish_id).await?;
    disk.assert_missing(&first_vn_path).await;

    // Verify Hooks::deleting on Invitation also deletes attached wish voice notes
    let second_path = "invitations/999/wishes/vn-hook-check.webm".to_owned();
    disk.put(&second_path, fake_webm_bytes()).await?;
    create!(Wish {
        invitation_id: inv.id,
        guest_name: "Dedi",
        message: "Doa",
        attendance: Wish::ATTENDANCE_HADIR,
        voice_note_path: Some(second_path.clone()),
        is_visible: true,
    })
    .await?;
    let fresh_inv = Invitation::find_or_fail(inv.id).await?;
    fresh_inv.delete().await?;
    disk.assert_missing(&second_path).await;

    Ok(())
}

#[laravel::test]
async fn quest_photobooth_renders_all_layouts_before_catch_all_and_stays_client_side(
    app: Application,
) -> laravel::Result<()> {
    app.seed(app::seeders::templates).await;
    let owner = User::factory().create().await?;
    let quest_tpl = Template::first_where(Template::slug.eq("kampung-bahagia-quest"))
        .await?
        .expect("kampung-bahagia-quest seeded");

    // Draft invitation must not expose photobooth route
    create!(Invitation {
        user_id: owner.id,
        template_id: quest_tpl.id,
        slug: "quest-pb-draft",
        status: Invitation::STATUS_DRAFT,
        groom_name: "Arif",
        bride_name: "Nadia",
        music_enabled: false,
        wishes_auto_approve: true,
    })
    .await?;

    app.get("/quest-pb-draft/photobooth").await.assert_not_found();
    app.get("/missing-slug-xyz/photobooth").await.assert_not_found();

    // Published invitation renders complete 3-step client-side photobooth
    create!(Invitation {
        user_id: owner.id,
        template_id: quest_tpl.id,
        slug: "quest-pb-live",
        status: Invitation::STATUS_PUBLISHED,
        groom_name: "Arif Pratama",
        groom_nickname: Some("Arif".to_owned()),
        bride_name: "Nadia Lestari",
        bride_nickname: Some("Nadia".to_owned()),
        music_enabled: false,
        wishes_auto_approve: true,
        published_at: laravel::now(),
    })
    .await?;

    // Quest world modal links directly to /{slug}/photobooth
    app.get("/quest-pb-live")
        .await
        .assert_ok()
        .assert_see("/quest-pb-live/photobooth")
        .assert_see("data-quest-photobooth-link");

    // Photobooth page renders all 4 layouts, pre-permission primer, privacy notice, and ZERO upload forms
    app.get("/quest-pb-live/photobooth")
        .await
        .assert_ok()
        .assert_see("Nadia &amp; Arif")
        .assert_see("Pilih tata letak")
        .assert_see("data-layout-card=\"strip\"")
        .assert_see("data-layout-card=\"grid\"")
        .assert_see("data-layout-card=\"portrait\"")
        .assert_see("data-layout-card=\"duet\"")
        .assert_see("Sebelum kamera menyala")
        .assert_see("Lanjutkan ke kamera")
        .assert_see("Pilih foto dari galeri")
        .assert_see("Nanti saja")
        .assert_see("Unduh PNG")
        .assert_see("Ulangi Sesi")
        .assert_see("href=\"/quest-pb-live\"")
        .assert_dont_see("<form action=")
        .assert_dont_see("enctype=\"multipart/form-data\"");

    // Required static assets exist
    for asset in [
        "public/images/templates/kampung-bahagia-quest/photobooth-hero.jpg",
        "public/images/templates/kampung-bahagia-quest/photobooth-camera.svg",
        "public/images/templates/kampung-bahagia-quest/frames/ivory-floral.svg",
        "public/images/templates/kampung-bahagia-quest/frames/nusantara-gold.svg",
        "public/images/templates/kampung-bahagia-quest/frames/minimal-clean.svg",
    ] {
        assert!(
            std::path::Path::new(asset).exists(),
            "missing photobooth asset: {asset}"
        );
    }

    Ok(())
}
