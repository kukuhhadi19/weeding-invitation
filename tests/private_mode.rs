use app::models::{Event, Invitation, Template, User, Wish};
use app::services::privacy;
use laravel::db;
use laravel::model::create;
use laravel::testing::prelude::*;

#[test]
fn privacy_pin_validation_and_salted_hashing() {
    assert_eq!(privacy::validate_pin("1234"), Ok("1234".to_owned()));
    assert_eq!(privacy::validate_pin("Ab12Cd34"), Ok("Ab12Cd34".to_owned()));
    assert!(privacy::validate_pin("123").is_err());
    assert!(privacy::validate_pin("123456789").is_err());
    assert!(privacy::validate_pin("ab-cd").is_err());
    assert!(privacy::validate_pin("12 34").is_err());

    let h1 = privacy::hash_access_code("KUKUH27");
    let h2 = privacy::hash_access_code("KUKUH27");
    assert_ne!(h1, h2, "each hash must use a unique random salt");
    assert!(privacy::verify_access_code("KUKUH27", &h1));
    assert!(!privacy::verify_access_code("SALAH1", &h1));
    assert!(!privacy::verify_access_code("KUKUH27", "invalid-hash"));
}

#[laravel::test]
async fn template_photobooth_preview_works_without_publishing(app: Application) -> laravel::Result<()> {
    app.seed(app::seeders::templates).await;
    let user = User::factory().create().await?;

    // Unauthenticated users are redirected to login
    app.get("/templates/kampung-bahagia-quest/photobooth")
        .await
        .assert_redirect_to("/login");

    // Template preview render links directly to preview photobooth
    app.get("/templates/kampung-bahagia-quest/render")
        .acting_as(&user)
        .await
        .assert_ok()
        .assert_see("/templates/kampung-bahagia-quest/photobooth")
        .assert_see("data-quest-photobooth-link");

    // Preview photobooth renders all 4 layouts cleanly with Pratinjau badge and zero upload forms
    app.get("/templates/kampung-bahagia-quest/photobooth")
        .acting_as(&user)
        .await
        .assert_ok()
        .assert_see("Pratinjau")
        .assert_see("data-layout-card=\"strip\"")
        .assert_see("data-layout-card=\"grid\"")
        .assert_see("data-layout-card=\"portrait\"")
        .assert_see("data-layout-card=\"duet\"")
        .assert_see("href=\"/templates/kampung-bahagia-quest/render\"")
        .assert_dont_see("<form action=");

    Ok(())
}

#[laravel::test]
async fn private_mode_blocks_leaks_sets_robots_header_and_throttles_unlock(app: Application) -> laravel::Result<()> {
    app.seed(app::seeders::templates).await;
    let owner = User::factory().create().await?;
    let intruder = User::factory().create().await?;
    let quest_tpl = Template::first_where(Template::slug.eq("kampung-bahagia-quest"))
        .await?
        .expect("kampung-bahagia-quest seeded");

    let inv = create!(Invitation {
        user_id: owner.id,
        template_id: quest_tpl.id,
        slug: "private-rahasia",
        status: Invitation::STATUS_PUBLISHED,
        groom_name: "RahasiaPria",
        bride_name: "RahasiaWanita",
        gift_info: Some(db::Json(vec![app::models::GiftAccount {
            account_type: "bank".to_owned(),
            provider: "Bank BCA".to_owned(),
            account_number: "9988776655".to_owned(),
            account_name: "RahasiaPemilik".to_owned(),
        }])),
        music_enabled: false,
        wishes_auto_approve: true,
        published_at: laravel::now(),
    })
    .await?;

    create!(Event {
        invitation_id: inv.id,
        event_type: Event::TYPE_RESEPSI,
        title: "Resepsi Rahasia",
        event_date: laravel::time::civil::date(2027, 6, 15),
        start_time: laravel::time::civil::time(10, 0, 0, 0),
        end_time: Some(laravel::time::civil::time(14, 0, 0, 0)),
        venue_name: "GedungRahasiaXYZ",
        venue_address: "Jl. Rahasia No. 42",
    })
    .await?;

    create!(Wish {
        invitation_id: inv.id,
        guest_name: "TamuRahasia",
        message: "DoaRahasiaPribadi",
        attendance: Wish::ATTENDANCE_HADIR,
        is_visible: true,
    })
    .await?;

    // IDOR guard: intruder cannot toggle privacy
    app.patch(format!("/invitations/{}/privacy", inv.id))
        .acting_as(&intruder)
        .header("accept", "application/json")
        .json(json!({ "is_private": true, "access_code": "1234" }))
        .await
        .assert_not_found();

    // Validation: invalid PIN rejected
    app.patch(format!("/invitations/{}/privacy", inv.id))
        .acting_as(&owner)
        .header("accept", "application/json")
        .json(json!({ "is_private": true, "access_code": "12" }))
        .await
        .assert_invalid(&["access_code"]);

    // Owner enables Private Mode with PIN and custom gate message
    app.patch(format!("/invitations/{}/privacy", inv.id))
        .acting_as(&owner)
        .header("accept", "application/json")
        .json(json!({
            "is_private": true,
            "access_code": "VIP2027",
            "private_message": "Khusus keluarga besar."
        }))
        .await
        .assert_ok();

    // Unauthorized GET /{slug} shows locked gate, anti-indexing header & meta, and ZERO leakage
    let gate = app.get("/private-rahasia").await;
    gate.assert_ok()
        .assert_header("x-robots-tag", privacy::ROBOTS_HEADER_VALUE)
        .assert_see("noindex, nofollow")
        .assert_see("Undangan Privat")
        .assert_see("Khusus keluarga besar.")
        .assert_dont_see("RahasiaPria")
        .assert_dont_see("RahasiaWanita")
        .assert_dont_see("GedungRahasiaXYZ")
        .assert_dont_see("Jl. Rahasia No. 42")
        .assert_dont_see("9988776655")
        .assert_dont_see("DoaRahasiaPribadi");

    // Fake ?guest=TOKEN does not bypass gate
    app.get("/private-rahasia?guest=fake-token")
        .await
        .assert_ok()
        .assert_see("Undangan Privat")
        .assert_dont_see("RahasiaPria");

    // Public JSON & Photobooth sub-routes return 403 + X-Robots-Tag with zero leakage
    app.get("/private-rahasia/wishes")
        .await
        .assert_status(403)
        .assert_header("x-robots-tag", privacy::ROBOTS_HEADER_VALUE)
        .assert_dont_see("DoaRahasiaPribadi");

    app.post("/private-rahasia/wishes")
        .header("accept", "application/json")
        .json(json!({ "guest_name": "Anon", "attendance": "hadir", "message": "Tes" }))
        .await
        .assert_status(403)
        .assert_header("x-robots-tag", privacy::ROBOTS_HEADER_VALUE);

    app.get("/private-rahasia/quest/greetings")
        .await
        .assert_status(403)
        .assert_header("x-robots-tag", privacy::ROBOTS_HEADER_VALUE);

    app.post("/private-rahasia/quest/greetings")
        .header("accept", "application/json")
        .json(json!({ "guest_name": "Anon", "emote": "wave", "message": "Halo" }))
        .await
        .assert_status(403)
        .assert_header("x-robots-tag", privacy::ROBOTS_HEADER_VALUE);

    app.get("/private-rahasia/photobooth")
        .await
        .assert_status(403)
        .assert_header("x-robots-tag", privacy::ROBOTS_HEADER_VALUE)
        .assert_see("Undangan Privat")
        .assert_dont_see("RahasiaPria")
        .assert_dont_see("GedungRahasiaXYZ");

    // 5 wrong unlock attempts return 422; 6th attempt returns 429 rate limited
    for _ in 0..5 {
        app.post("/private-rahasia/unlock")
            .header("accept", "application/json")
            .json(json!({ "access_code": "SALAH99" }))
            .await
            .assert_status(422);
    }

    app.post("/private-rahasia/unlock")
        .header("accept", "application/json")
        .json(json!({ "access_code": "VIP2027" }))
        .await
        .assert_status(429)
        .assert_header("x-robots-tag", privacy::ROBOTS_HEADER_VALUE);

    // Valid unlock tested against a fresh published private invitation (avoids relying on untrusted X-Forwarded-For)
    let inv_ok = create!(Invitation {
        user_id: owner.id,
        template_id: quest_tpl.id,
        slug: "private-unlock-ok",
        status: Invitation::STATUS_PUBLISHED,
        groom_name: "RahasiaPria",
        bride_name: "RahasiaWanita",
        music_enabled: false,
        wishes_auto_approve: true,
        published_at: laravel::now(),
    })
    .await?;

    create!(Event {
        invitation_id: inv_ok.id,
        event_type: Event::TYPE_RESEPSI,
        title: "Resepsi Rahasia",
        event_date: laravel::time::civil::date(2027, 6, 15),
        start_time: laravel::time::civil::time(10, 0, 0, 0),
        end_time: Some(laravel::time::civil::time(14, 0, 0, 0)),
        venue_name: "GedungRahasiaXYZ",
        venue_address: "Jl. Rahasia No. 42",
    })
    .await?;

    create!(Wish {
        invitation_id: inv_ok.id,
        guest_name: "TamuRahasia",
        message: "DoaRahasiaPribadi",
        attendance: Wish::ATTENDANCE_HADIR,
        is_visible: true,
    })
    .await?;

    app.patch(format!("/invitations/{}/privacy", inv_ok.id))
        .acting_as(&owner)
        .header("accept", "application/json")
        .json(json!({ "is_private": true, "access_code": "VIP2027" }))
        .await
        .assert_ok();

    let unlocked = app
        .post("/private-unlock-ok/unlock")
        .header("accept", "application/json")
        .json(json!({ "access_code": "VIP2027" }))
        .await;
    unlocked.assert_ok();

    let set_cookie = unlocked
        .header("set-cookie")
        .expect("HttpOnly unlock cookie must be set");
    assert!(set_cookie.contains(&privacy::cookie_name(inv_ok.id)));
    assert!(set_cookie.to_ascii_lowercase().contains("httponly"));

    let cookie_pair = set_cookie.split(';').next().expect("cookie name=value").to_owned();

    // Subsequent requests carrying the encrypted cookie unlock full invitation, wishes, and photobooth
    app.get("/private-unlock-ok")
        .header("cookie", &cookie_pair)
        .await
        .assert_ok()
        .assert_header("x-robots-tag", privacy::ROBOTS_HEADER_VALUE)
        .assert_see("noindex, nofollow")
        .assert_see("RahasiaPria")
        .assert_see("GedungRahasiaXYZ");

    app.get("/private-unlock-ok/wishes")
        .header("cookie", &cookie_pair)
        .await
        .assert_ok()
        .assert_header("x-robots-tag", privacy::ROBOTS_HEADER_VALUE)
        .assert_see("DoaRahasiaPribadi");

    app.get("/private-unlock-ok/photobooth")
        .header("cookie", &cookie_pair)
        .await
        .assert_ok()
        .assert_header("x-robots-tag", privacy::ROBOTS_HEADER_VALUE)
        .assert_see("Pilih tata letak");

    // Rotating the PIN immediately revokes the older unlock cookie
    app.patch(format!("/invitations/{}/privacy", inv_ok.id))
        .acting_as(&owner)
        .header("accept", "application/json")
        .json(json!({ "is_private": true, "access_code": "BARU2028" }))
        .await
        .assert_ok();

    app.get("/private-unlock-ok")
        .header("cookie", &cookie_pair)
        .await
        .assert_ok()
        .assert_see("Undangan Privat")
        .assert_dont_see("RahasiaPria");

    Ok(())
}
