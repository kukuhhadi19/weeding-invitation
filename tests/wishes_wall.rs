use app::models::{Invitation, Template, User, Wish};
use app::services::wish as wish_service;
use laravel::model::create;
use laravel::prelude::*;
use laravel::testing::prelude::*;
use serde_json::json;

async fn setup_published_invitation(
    app: &Application,
    slug: &str,
    auto_approve: bool,
) -> laravel::Result<(User, Invitation)> {
    app.seed(app::seeders::categories).await;
    app.seed(app::seeders::templates).await;

    let template = Template::first_where(Template::is_active.eq(true))
        .await?
        .expect("seeded active template");

    let host = create!(User {
        name: "Host Pasangan",
        email: format!("{slug}@example.com"),
        password: "Password123",
        email_verified_at: laravel::now(),
    })
    .await?;

    let invitation = create!(Invitation {
        user: &host,
        template: &template,
        slug,
        status: Invitation::STATUS_PUBLISHED,
        groom_name: "Dimas Pratama",
        bride_name: "Siti Rahma",
        music_enabled: false,
        wishes_auto_approve: auto_approve,
        published_at: Some(laravel::now()),
    })
    .await?;

    Ok((host, invitation))
}

#[laravel::test]
async fn public_wall_submit_moderation_and_draft_protection(app: Application) -> laravel::Result<()> {
    let (host, invitation) = setup_published_invitation(&app, "dimas-siti", true).await?;
    let template = Template::find_or_fail(invitation.template_id).await?;

    let draft = create!(Invitation {
        user: &host,
        template: &template,
        slug: "masih-draft",
        status: Invitation::STATUS_DRAFT,
        groom_name: "Draft Pria",
        bride_name: "Draft Wanita",
        music_enabled: false,
        wishes_auto_approve: true,
    })
    .await?;

    // Draft & reserved slugs cannot be accessed or posted to publicly.
    app.get(format!("/{}/wishes", draft.slug)).await.assert_not_found();
    app.post(format!("/{}/wishes", draft.slug))
        .header("accept", "application/json")
        .json(json!({
            "guest_name": "Tamu",
            "message": "Selamat ya",
            "attendance": "hadir",
        }))
        .await
        .assert_not_found();
    app.get("/admin/wishes").await.assert_not_found();

    // Published invitation renders Wall of Wishes + CSRF meta + personalized ?to=
    app.get("/dimas-siti?to=Budi%20Santoso")
        .await
        .assert_ok()
        .assert_see("wall-of-wishes")
        .assert_see("csrf-token")
        .assert_see("Kirim Ucapan &amp; Doa");

    // JSON wish submission strips HTML, records client IP, and returns 201
    app.post("/dimas-siti/wishes")
        .with_ip([10, 1, 0, 5])
        .header("accept", "application/json")
        .json(json!({
            "guest_name": "<b>Rina Melati</b>",
            "message": "<script>alert(1)</script>Selamat menempuh hidup baru, semoga sakinah!",
            "attendance": "hadir",
            "website": "",
        }))
        .await
        .assert_status(201)
        .assert_json_matches(|j| {
            j.equals("ok", true)
                .equals("pending_moderation", false)
                .scope("wish", |w| {
                    w.equals("name", "Rina Melati")
                        .equals("attendance", "hadir")
                        .equals("attendance_label", "Hadir")
                        .equals("message", "alert(1)Selamat menempuh hidup baru, semoga sakinah!")
                        .etc()
                })
                .scope("summary", |s| {
                    s.equals("total", 1).equals("hadir", 1).equals("has_more", false).etc()
                })
                .etc()
        });

    let stored = Wish::query()
        .filter(Wish::invitation_id.eq(invitation.id))
        .first()
        .await?
        .expect("wish persisted");
    assert_eq!(stored.ip_address.as_deref(), Some("10.1.0.5"));
    assert!(stored.is_visible);

    // SSR HTML includes persisted wish
    app.get("/dimas-siti")
        .await
        .assert_ok()
        .assert_see("Rina Melati")
        .assert_see("Selamat menempuh hidup baru, semoga sakinah!");

    // Plain HTML form POST fallback redirects cleanly to #wall-of-wishes
    app.post("/dimas-siti/wishes")
        .with_ip([10, 1, 0, 6])
        .form([
            ("guest_name", "Agus Wijaya"),
            ("message", "Barakallah untuk kedua mempelai."),
            ("attendance", "belum_pasti"),
            ("website", ""),
        ])
        .await
        .assert_redirect_to("/dimas-siti#wall-of-wishes");

    // Invitation with wishes_auto_approve = false stores hidden wish (Issue #14 moderation-ready)
    let moderated = create!(Invitation {
        user: &host,
        template: &template,
        slug: "dimas-siti-moderated",
        status: Invitation::STATUS_PUBLISHED,
        groom_name: "Dimas",
        bride_name: "Siti",
        music_enabled: false,
        wishes_auto_approve: false,
        published_at: Some(laravel::now()),
    })
    .await?;

    app.post("/dimas-siti-moderated/wishes")
        .with_ip([10, 1, 0, 7])
        .header("accept", "application/json")
        .json(json!({
            "guest_name": "Tamu Moderasi",
            "message": "Semoga bahagia selalu!",
            "attendance": "tidak_hadir",
        }))
        .await
        .assert_status(201)
        .assert_json_matches(|j| {
            j.equals("ok", true)
                .equals("pending_moderation", true)
                .equals("wish", serde_json::Value::Null)
                .scope("summary", |s| s.equals("total", 0).etc())
                .etc()
        });

    let mod_row = Wish::query()
        .filter(Wish::invitation_id.eq(moderated.id))
        .first()
        .await?
        .expect("moderated wish persisted");
    assert!(!mod_row.is_visible);

    app.get("/dimas-siti-moderated/wishes")
        .await
        .assert_ok()
        .assert_json_matches(|j| {
            j.equals("wishes", serde_json::Value::Array(vec![]))
                .scope("summary", |s| s.equals("total", 0).etc())
                .etc()
        });

    Ok(())
}

#[laravel::test]
async fn wish_validation_honeypot_and_indonesian_profanity_filter(app: Application) -> laravel::Result<()> {
    let (_host, invitation) = setup_published_invitation(&app, "uji-filter", true).await?;

    // Message > 500 chars -> 422
    let too_long = "a".repeat(501);
    app.post("/uji-filter/wishes")
        .with_ip([10, 2, 0, 1])
        .header("accept", "application/json")
        .json(json!({
            "guest_name": "Dewi",
            "message": too_long,
            "attendance": "hadir",
        }))
        .await
        .assert_invalid(&["message"]);

    // Invalid attendance & blank name -> 422
    app.post("/uji-filter/wishes")
        .with_ip([10, 2, 0, 1])
        .header("accept", "application/json")
        .json(json!({
            "guest_name": "   ",
            "message": "Selamat ya!",
            "attendance": "ngasal",
        }))
        .await
        .assert_invalid(&["guest_name", "attendance"]);

    // Indonesian profanity (plain + leetspeak) -> 422, does NOT store DB row, does NOT burn IP quota
    app.post("/uji-filter/wishes")
        .with_ip([10, 2, 0, 1])
        .header("accept", "application/json")
        .json(json!({
            "guest_name": "Tamu Iseng",
            "message": "Dasar g0bl0k anjiiing!",
            "attendance": "hadir",
        }))
        .await
        .assert_invalid(&["message"]);

    assert!(wish_service::contains_profanity("dasar anjing"));
    assert!(wish_service::contains_profanity("g0bl0k banget"));
    assert!(!wish_service::contains_profanity(
        "Selamat masuk lembaran baru, ketahui bahwa doa terbaik selalu menyertai. Tabib terbaik pun ikut berbahagia."
    ));

    // Honeypot filled -> silent 200 drop, zero DB rows, no rate limit burned
    app.post("/uji-filter/wishes")
        .with_ip([10, 2, 0, 1])
        .header("accept", "application/json")
        .json(json!({
            "guest_name": "Spam Bot",
            "message": "Visit cheap casino links!",
            "attendance": "hadir",
            "website": "https://spam-bot.example.com",
        }))
        .await
        .assert_status(200);

    let count_after_spam = Wish::query()
        .filter(Wish::invitation_id.eq(invitation.id))
        .count()
        .await?;
    assert_eq!(count_after_spam, 0);

    // Same IP can still post a legitimate Indonesian greeting right away (exact 500 chars allowed)
    let exact_500 = format!(
        "Selamat masuk ke rumah tangga baru, semoga sakinah! {}",
        "x".repeat(500 - "Selamat masuk ke rumah tangga baru, semoga sakinah! ".chars().count())
    );
    app.post("/uji-filter/wishes")
        .with_ip([10, 2, 0, 1])
        .header("accept", "application/json")
        .json(json!({
            "guest_name": "Dewi Lestari",
            "message": exact_500,
            "attendance": "hadir",
            "website": "",
        }))
        .await
        .assert_status(201);

    Ok(())
}

#[laravel::test]
async fn wish_submission_is_rate_limited_to_once_per_5_minutes_per_ip(app: Application) -> laravel::Result<()> {
    let _ = setup_published_invitation(&app, "uji-ratelimit", true).await?;

    // 1st wish from IP 10.3.0.1 succeeds
    app.post("/uji-ratelimit/wishes")
        .with_ip([10, 3, 0, 1])
        .header("accept", "application/json")
        .json(json!({
            "guest_name": "Tamu Satu",
            "message": "Selamat menempuh hidup baru!",
            "attendance": "hadir",
        }))
        .await
        .assert_status(201);

    // 2nd immediate wish from same IP -> 429 Too Many Requests
    app.post("/uji-ratelimit/wishes")
        .with_ip([10, 3, 0, 1])
        .header("accept", "application/json")
        .json(json!({
            "guest_name": "Tamu Satu Lagi",
            "message": "Kirim kedua langsung.",
            "attendance": "hadir",
        }))
        .await
        .assert_status(429)
        .assert_header("x-ratelimit-remaining", "0");

    // Different IP succeeds immediately
    app.post("/uji-ratelimit/wishes")
        .with_ip([10, 3, 0, 2])
        .header("accept", "application/json")
        .json(json!({
            "guest_name": "Tamu Dua",
            "message": "Selamat berbahagia!",
            "attendance": "tidak_hadir",
        }))
        .await
        .assert_status(201);

    // After 5 minutes + 1 second, first IP can submit again
    app.travel(301.seconds());

    app.post("/uji-ratelimit/wishes")
        .with_ip([10, 3, 0, 1])
        .header("accept", "application/json")
        .json(json!({
            "guest_name": "Tamu Satu Kembali",
            "message": "Tambahan doa setelah lima menit.",
            "attendance": "belum_pasti",
        }))
        .await
        .assert_status(201);

    Ok(())
}

#[laravel::test]
async fn wishes_pagination_loads_ten_per_batch_newest_first(app: Application) -> laravel::Result<()> {
    let (_host, invitation) = setup_published_invitation(&app, "uji-paginasi", true).await?;

    for idx in 1..=15 {
        let attendance = match idx % 3 {
            0 => Wish::ATTENDANCE_TIDAK_HADIR,
            1 => Wish::ATTENDANCE_HADIR,
            _ => Wish::ATTENDANCE_BELUM_PASTI,
        };
        create!(Wish {
            invitation_id: invitation.id,
            guest_name: format!("Tamu #{idx:02}"),
            message: format!("Doa terbaik ke-{idx}"),
            attendance,
            ip_address: Some("10.4.0.1".to_owned()),
            is_visible: true,
        })
        .await?;
    }

    // Hidden rows should never leak into visible totals or pagination pages
    create!(Wish {
        invitation_id: invitation.id,
        guest_name: "Tamu Tersembunyi",
        message: "Belum disetujui",
        attendance: Wish::ATTENDANCE_HADIR,
        ip_address: Some("10.4.0.2".to_owned()),
        is_visible: false,
    })
    .await?;

    // Page 1: 10 newest visible items (#15 down to #06)
    let page1 = app.get("/uji-paginasi/wishes?page=1").await;
    page1
        .assert_ok()
        .assert_json_matches(|j| {
            j.scope("summary", |s| {
                s.equals("total", 15)
                    .equals("current_page", 1)
                    .equals("last_page", 2)
                    .equals("has_more", true)
                    .equals("next_page", 2)
                    .equals("per_page", 10)
                    .equals("hadir", 5)
                    .equals("belum_pasti", 5)
                    .equals("tidak_hadir", 5)
                    .etc()
            })
            .etc()
        })
        .assert_see("Tamu #15")
        .assert_see("Tamu #06")
        .assert_dont_see("Tamu #05")
        .assert_dont_see("Tamu Tersembunyi");

    // Page 2: remaining 5 items (#05 down to #01)
    let page2 = app.get("/uji-paginasi/wishes?page=2").await;
    page2
        .assert_ok()
        .assert_json_matches(|j| {
            j.scope("summary", |s| {
                s.equals("total", 15)
                    .equals("current_page", 2)
                    .equals("last_page", 2)
                    .equals("has_more", false)
                    .equals("next_page", serde_json::Value::Null)
                    .etc()
            })
            .etc()
        })
        .assert_see("Tamu #05")
        .assert_see("Tamu #01")
        .assert_dont_see("Tamu #15")
        .assert_dont_see("Tamu Tersembunyi");

    Ok(())
}
