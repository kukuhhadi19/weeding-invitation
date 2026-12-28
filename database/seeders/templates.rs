use laravel::db::seeder;
use laravel::model::create;

use crate::models::{Category, Template, ThemeConfig};

#[seeder(without_events)]
pub async fn templates() -> laravel::Result<()> {
    super::categories().await?;

    let all_categories = Category::query().order_by(Category::sort_order).get().await?;
    let Some(fallback) = all_categories.first() else {
        return Ok(());
    };

    let specs = [
        (
            "Classic Floral Ivory",
            "classic-floral-ivory",
            "klasik",
            "invitation-templates.classic-floral",
            false,
            "/images/templates/classic-floral-ivory.jpg",
            ThemeConfig {
                primary_color: "#8B5E3C".to_owned(),
                secondary_color: "#F5E6D3".to_owned(),
                accent_color: "#D4A574".to_owned(),
                font_heading: "Playfair Display".to_owned(),
                font_body: "Lexend Deca".to_owned(),
                background_pattern: "floral-01".to_owned(),
                button_style: "rounded".to_owned(),
                button_color: "#8B5E3C".to_owned(),
                button_text_color: "#FFFFFF".to_owned(),
                section_divider: "wave".to_owned(),
            },
        ),
        (
            "Modern Minimalist Nordic",
            "modern-minimalist-nordic",
            "minimalis",
            "invitation-templates.modern-minimalist",
            false,
            "/images/templates/modern-minimalist-nordic.jpg",
            ThemeConfig {
                primary_color: "#165DFF".to_owned(),
                secondary_color: "#EFF2F7".to_owned(),
                accent_color: "#080C1A".to_owned(),
                font_heading: "Lexend Deca".to_owned(),
                font_body: "Inter".to_owned(),
                background_pattern: "minimal-dots".to_owned(),
                button_style: "pill".to_owned(),
                button_color: "#165DFF".to_owned(),
                button_text_color: "#FFFFFF".to_owned(),
                section_divider: "none".to_owned(),
            },
        ),
        (
            "Kirana Adat Nusantara",
            "kirana-adat-nusantara",
            "adat-tradisional",
            "invitation-templates.adat-nusantara",
            true,
            "/images/templates/kirana-adat-nusantara.jpg",
            ThemeConfig {
                primary_color: "#7C2D12".to_owned(),
                secondary_color: "#FEF3C7".to_owned(),
                accent_color: "#D97706".to_owned(),
                font_heading: "Cormorant Garamond".to_owned(),
                font_body: "Plus Jakarta Sans".to_owned(),
                background_pattern: "batik-01".to_owned(),
                button_style: "square".to_owned(),
                button_color: "#7C2D12".to_owned(),
                button_text_color: "#FFFFFF".to_owned(),
                section_divider: "arch".to_owned(),
            },
        ),
        (
            "Rustic Botanical Sage",
            "rustic-botanical-sage",
            "floral",
            "invitation-templates.rustic-garden",
            true,
            "/images/templates/rustic-botanical-sage.jpg",
            ThemeConfig {
                primary_color: "#2F5D50".to_owned(),
                secondary_color: "#ECFDF5".to_owned(),
                accent_color: "#5C8D7B".to_owned(),
                font_heading: "Lora".to_owned(),
                font_body: "Lato".to_owned(),
                background_pattern: "botanical-01".to_owned(),
                button_style: "pill".to_owned(),
                button_color: "#2F5D50".to_owned(),
                button_text_color: "#FFFFFF".to_owned(),
                section_divider: "curve".to_owned(),
            },
        ),
        (
            "Kampung Bahagia Quest",
            "kampung-bahagia-quest",
            "interaktif",
            "invitation-templates.kampung-bahagia-quest",
            true,
            "/images/templates/kampung-bahagia-quest.jpg",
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
            },
        ),
    ];

    for (name, slug, category_slug, blade_path, is_premium, thumbnail_path, theme_config) in specs {
        let category = all_categories
            .iter()
            .find(|cat| cat.slug == category_slug)
            .unwrap_or(fallback);
        let template_key = slug.to_owned();

        Template::update_or_create(
            Template::slug.eq(slug),
            create!(Template {
                category_id: category.id,
                name,
                template_key,
                blade_path,
                thumbnail_path: Some(thumbnail_path.to_owned()),
                is_premium,
                is_active: true,
                theme_config,
                ..
            }),
        )
        .await?;
    }

    Ok(())
}
