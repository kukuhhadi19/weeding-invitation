use app::models::{Invitation, Template, User};
use app::services::quest;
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
