use std::path::Path;

use app::models::{Category, Invitation, Template, ThemeConfig, User};
use app::services::theme_config;
use laravel::model::create;
use laravel::testing::prelude::*;

fn quest_theme_config() -> ThemeConfig {
    ThemeConfig {
        primary_color: "#213F35".to_owned(),
        secondary_color: "#FBF7E9".to_owned(),
        accent_color: "#E1C27A".to_owned(),
        font_heading: "VT323".to_owned(),
        font_body: "Plus Jakarta Sans".to_owned(),
        background_pattern: "pixel-village".to_owned(),
        button_style: "square".to_owned(),
        button_color: "#E1C27A".to_owned(),
        button_text_color: "#173B32".to_owned(),
        section_divider: "rpg-parchment".to_owned(),
    }
}

#[laravel::test]
async fn quest_seeder_is_idempotent_and_catalog_filters_interaktif(app: Application) -> laravel::Result<()> {
    app.seed(app::seeders::templates).await;
    app.seed(app::seeders::templates).await;

    let categories = Category::all().await?;
    assert_eq!(categories.len(), 6);
    assert!(categories.iter().any(|c| c.slug == "interaktif" && c.is_active));

    let templates = Template::all().await?;
    assert_eq!(templates.len(), 5);

    let quest = Template::first_where(Template::slug.eq("kampung-bahagia-quest"))
        .await?
        .expect("kampung-bahagia-quest seeded");
    assert!(quest.is_premium);
    assert!(quest.is_active);
    assert_eq!(quest.blade_path, "invitation-templates.kampung-bahagia-quest");
    assert_eq!(
        quest.thumbnail_path.as_deref(),
        Some("/images/templates/kampung-bahagia-quest.jpg")
    );
    assert_eq!(quest.theme_config.font_heading, "VT323");

    let user = User::factory().create().await?;

    app.get("/templates?category=interaktif")
        .acting_as(&user)
        .await
        .assert_ok()
        .assert_see("Kampung Bahagia Quest")
        .assert_see("/images/templates/kampung-bahagia-quest.jpg");

    app.get("/templates?tier=premium")
        .acting_as(&user)
        .await
        .assert_ok()
        .assert_see("Kampung Bahagia Quest");

    app.get("/templates?tier=free")
        .acting_as(&user)
        .await
        .assert_ok()
        .assert_dont_see("Kampung Bahagia Quest");

    app.get("/templates/kampung-bahagia-quest/preview")
        .acting_as(&user)
        .await
        .assert_ok()
        .assert_view_is("templates.preview");

    app.get("/templates/kampung-bahagia-quest/render")
        .acting_as(&user)
        .await
        .assert_ok()
        .assert_see("Raka Pratama")
        .assert_see("Dina Lestari");

    Ok(())
}

#[test]
fn quest_theme_tokens_and_google_fonts_url_are_valid() {
    assert!(theme_config::is_valid_blade_path(
        "invitation-templates.kampung-bahagia-quest"
    ));

    let cfg = quest_theme_config();
    let validated = theme_config::validate_theme_config(&cfg).expect("quest theme valid");
    assert_eq!(validated.font_heading, "VT323");
    assert_eq!(validated.background_pattern, "pixel-village");
    assert_eq!(validated.section_divider, "rpg-parchment");

    let url = theme_config::google_fonts_url(&validated);
    assert!(url.contains("family=VT323&"));
    assert!(!url.contains("VT323:ital"));

    let mut silkscreen_cfg = cfg.clone();
    silkscreen_cfg.font_heading = "Silkscreen".to_owned();
    let silk_validated = theme_config::validate_theme_config(&silkscreen_cfg).expect("silkscreen valid");
    assert!(theme_config::google_fonts_url(&silk_validated).contains("family=Silkscreen:wght@400;700"));

    let css = theme_config::css_variables_declaration(&validated);
    assert!(css.contains("'VT323', monospace"));

    let pattern = theme_config::pattern_css(&validated);
    assert!(pattern.contains("16px 16px"));

    let mut bad_cfg = cfg;
    bad_cfg.font_heading = "UnknownFont".to_owned();
    assert!(theme_config::validate_theme_config(&bad_cfg).is_err());
}

#[test]
fn quest_original_assets_exist_and_stay_under_budget() {
    let required = [
        "public/images/templates/kampung-bahagia-quest.jpg",
        "public/images/templates/kampung-bahagia-quest/village-map.jpg",
        "public/images/templates/kampung-bahagia-quest/avatar-pria.png",
        "public/images/templates/kampung-bahagia-quest/avatar-wanita.png",
        "public/images/templates/kampung-bahagia-quest/icons/mempelai.svg",
        "public/images/templates/kampung-bahagia-quest/icons/acara.svg",
        "public/images/templates/kampung-bahagia-quest/icons/galeri.svg",
        "public/images/templates/kampung-bahagia-quest/icons/ucapan.svg",
        "public/images/templates/kampung-bahagia-quest/icons/hadiah.svg",
        "public/images/templates/kampung-bahagia-quest/icons/photobooth.svg",
    ];

    let mut total_bytes: u64 = 0;
    for rel in required {
        let path = Path::new(rel);
        assert!(path.exists(), "missing required Quest asset: {rel}");
        total_bytes += std::fs::metadata(path).expect("asset metadata").len();
    }

    assert!(
        total_bytes <= 1_572_864,
        "Quest Q1 initial asset bundle too large: {total_bytes} bytes (> 1.5 MiB)"
    );
}

#[laravel::test]
async fn quest_cover_shell_renders_avatar_language_and_escapes_guest_name(app: Application) -> laravel::Result<()> {
    app.seed(app::seeders::templates).await;
    let user = User::factory().create().await?;
    let quest = Template::first_where(Template::slug.eq("kampung-bahagia-quest"))
        .await?
        .expect("kampung-bahagia-quest seeded");

    create!(Invitation {
        user_id: user.id,
        template_id: quest.id,
        slug: "quest-cover-demo",
        status: Invitation::STATUS_PUBLISHED,
        groom_name: "Arif Santoso",
        bride_name: "Nadia Putri",
        music_enabled: false,
        wishes_auto_approve: true,
        published_at: laravel::now(),
    })
    .await?;

    app.get("/quest-cover-demo?to=Budi%20Santoso")
        .await
        .assert_ok()
        .assert_see("max-w-[480px]")
        .assert_see("kampungBahagiaQuest")
        .assert_see("avatar-pria.png")
        .assert_see("avatar-wanita.png")
        .assert_see("village-map.jpg")
        .assert_see("MASUK KAMPUNG")
        .assert_see("Bahasa Indonesia")
        .assert_see("English")
        .assert_see("Mode Sederhana")
        .assert_see("image-rendering: pixelated")
        .assert_see("Budi Santoso");

    app.get("/quest-cover-demo?to=Keluarga%20%3Cscript%3Ealert(1)%3C%2Fscript%3E")
        .await
        .assert_ok()
        .assert_dont_see("<script>alert(1)</script>")
        .assert_dont_see("<script>")
        .assert_see("Keluarga");

    Ok(())
}

#[laravel::test]
async fn quest_world_map_dock_landmarks_and_single_music_instance(app: Application) -> laravel::Result<()> {
    app.seed(app::seeders::templates).await;
    let user = User::factory().create().await?;
    let quest = Template::first_where(Template::slug.eq("kampung-bahagia-quest"))
        .await?
        .expect("kampung-bahagia-quest seeded");

    create!(Invitation {
        user_id: user.id,
        template_id: quest.id,
        slug: "quest-world-demo",
        status: Invitation::STATUS_PUBLISHED,
        groom_name: "Arif Santoso",
        bride_name: "Nadia Putri",
        music_enabled: true,
        music_url: Some("audio/romantic-piano.wav".to_owned()),
        wishes_auto_approve: true,
        published_at: laravel::now(),
    })
    .await?;

    let body = app
        .get("/quest-world-demo")
        .await
        .assert_ok()
        .assert_see("data-landmark=\"couple\"")
        .assert_see("data-landmark=\"gallery\"")
        .assert_see("data-landmark=\"wishes\"")
        .assert_see("data-landmark=\"gift\"")
        .assert_see("data-landmark=\"events\"")
        .assert_see("data-landmark=\"photobooth\"")
        .assert_see("prefers-reduced-motion: reduce")
        .assert_see("overflow-x-auto snap-x")
        .assert_see("visitedCouple")
        .text();

    assert_eq!(
        body.matches("x-data=\"invitationMusic(").count(),
        1,
        "music player must only mount once across Quest world and simple modes"
    );

    Ok(())
}

#[laravel::test]
async fn quest_rpg_modals_simple_view_and_single_wishes_instance(app: Application) -> laravel::Result<()> {
    app.seed(app::seeders::templates).await;
    let user = User::factory().create().await?;
    let quest = Template::first_where(Template::slug.eq("kampung-bahagia-quest"))
        .await?
        .expect("kampung-bahagia-quest seeded");

    let invitation = create!(Invitation {
        user_id: user.id,
        template_id: quest.id,
        slug: "quest-modals-demo",
        status: Invitation::STATUS_PUBLISHED,
        groom_name: "Arif Santoso",
        bride_name: "Nadia Putri",
        music_enabled: false,
        wishes_auto_approve: true,
        published_at: laravel::now(),
    })
    .await?;

    let body = app
        .get("/quest-modals-demo")
        .await
        .assert_ok()
        .assert_see("data-quest-modal=\"couple\"")
        .assert_see("data-quest-modal=\"events\"")
        .assert_see("data-quest-modal=\"gallery\"")
        .assert_see("data-quest-modal=\"gift\"")
        .assert_see("data-quest-modal=\"photobooth\"")
        .assert_see("data-quest-modal-close")
        .assert_see("Pasangan Bahagia")
        .assert_see("Kapan &amp; di Mana")
        .assert_see("Album Foto")
        .assert_see("Kotak Hadiah")
        .assert_see("wall-of-wishes")
        .assert_see("kbq-modal-title-wishes")
        .assert_see("aria-modal=\"true\"")
        .text();

    assert_eq!(
        body.matches("id=\"wall-of-wishes\"").count(),
        1,
        "wishes wall must only mount once across RPG modal and Simple Mode"
    );

    // Ensure XSS payload inside guest wishes posted via existing endpoint stays escaped on Quest page
    let _ = app
        .post(format!("/{}/wishes", invitation.slug))
        .header("accept", "application/json")
        .json(json!({
            "guest_name": "Tamu Uji",
            "attendance": "hadir",
            "message": "Selamat menempuh hidup baru <script>alert('xss')</script>",
            "website": ""
        }))
        .await
        .assert_created();

    app.get("/quest-modals-demo")
        .await
        .assert_ok()
        .assert_see("Selamat menempuh hidup baru")
        .assert_dont_see("<script>alert('xss')</script>");

    Ok(())
}

#[test]
fn quest_q2_canvas_map_and_sprite_sheets_are_valid() {
    let required = [
        "public/images/templates/kampung-bahagia-quest/map.json",
        "public/images/templates/kampung-bahagia-quest/tileset.png",
        "public/images/templates/kampung-bahagia-quest/pria-sprite.png",
        "public/images/templates/kampung-bahagia-quest/wanita-sprite.png",
    ];
    for rel in required {
        assert!(Path::new(rel).exists(), "missing Q2 asset: {rel}");
    }

    let raw_map =
        std::fs::read_to_string("public/images/templates/kampung-bahagia-quest/map.json").expect("read map.json");
    let map: serde_json::Value = serde_json::from_str(&raw_map).expect("valid map json");
    assert_eq!(map["worldWidth"], 480);
    assert_eq!(map["worldHeight"], 853);
    assert!(map["collisions"].as_array().is_some_and(|a| a.len() >= 10));
    assert!(map["landmarks"].as_array().is_some_and(|a| a.len() == 6));

    // Verify PNG sprite sheets decode as 256x256 (4x4 grid of 64x64 high-detail frames)
    for sprite in [
        "public/images/templates/kampung-bahagia-quest/pria-sprite.png",
        "public/images/templates/kampung-bahagia-quest/wanita-sprite.png",
    ] {
        let img = image::open(sprite).expect("decode sprite sheet");
        assert_eq!(img.width(), 256, "{sprite} must be 4x64px wide");
        assert_eq!(img.height(), 256, "{sprite} must be 4x64px tall");
    }

    let tileset = image::open("public/images/templates/kampung-bahagia-quest/tileset.png").expect("decode tileset");
    assert_eq!(tileset.width(), 64);
    assert_eq!(tileset.height(), 16);
}

#[laravel::test]
async fn quest_world_mounts_canvas_with_q1_fallback(app: Application) -> laravel::Result<()> {
    app.seed(app::seeders::templates).await;
    let user = User::factory().create().await?;
    let quest = Template::first_where(Template::slug.eq("kampung-bahagia-quest"))
        .await?
        .expect("kampung-bahagia-quest seeded");

    create!(Invitation {
        user_id: user.id,
        template_id: quest.id,
        slug: "quest-canvas-demo",
        status: Invitation::STATUS_PUBLISHED,
        groom_name: "Arif Santoso",
        bride_name: "Nadia Putri",
        music_enabled: false,
        wishes_auto_approve: true,
        published_at: laravel::now(),
    })
    .await?;

    app.get("/quest-canvas-demo")
        .await
        .assert_ok()
        .assert_see("data-quest-canvas")
        .assert_see("x-ref=\"questCanvas\"")
        .assert_see("useCanvas && canvasReady")
        .assert_see("data-quest-joystick")
        .assert_see("data-quest-action")
        .assert_see("data-quest-prompt")
        .assert_see("touch-none")
        .assert_see("village-map.jpg");

    Ok(())
}
