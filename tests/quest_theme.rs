use std::path::Path;

use app::models::{Category, Template, ThemeConfig, User};
use app::services::theme_config;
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
