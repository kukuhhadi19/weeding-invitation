use std::sync::OnceLock;

use regex::Regex;
use serde::Serialize;

use crate::models::ThemeConfig;

pub const FONT_HEADINGS: &[&str] = &[
    "Playfair Display",
    "Cormorant Garamond",
    "Lora",
    "Merriweather",
    "Lexend Deca",
    "VT323",
    "Silkscreen",
];

pub const FONT_BODIES: &[&str] = &["Lexend Deca", "Plus Jakarta Sans", "Lato", "Inter"];

pub const BUTTON_STYLES: &[(&str, &str)] = &[
    ("rounded", "Rounded (12px)"),
    ("pill", "Pill (Full)"),
    ("square", "Kotak Tegas"),
];

pub const BACKGROUND_PATTERNS: &[(&str, &str)] = &[
    ("none", "Polos Minimalis"),
    ("floral-01", "Motif Floral Halus"),
    ("batik-01", "Ornamen Nusantara"),
    ("minimal-dots", "Titik Geometris"),
    ("botanical-01", "Daun Botanical"),
    ("pixel-village", "Desa Pixel 16-bit"),
];

pub const SECTION_DIVIDERS: &[(&str, &str)] = &[
    ("none", "Garis Lurus"),
    ("wave", "Gelombang Halus"),
    ("curve", "Kurva Elegan"),
    ("arch", "Bingkai Lengkung"),
    ("rpg-parchment", "Bingkai Parchment RPG"),
];

#[derive(Clone, Copy, Debug, Serialize)]
pub struct LayoutInfo {
    pub key: &'static str,
    pub label: &'static str,
    pub description: &'static str,
}

pub const LAYOUTS: &[LayoutInfo] = &[
    LayoutInfo {
        key: "invitation-templates.classic-floral",
        label: "Klasik Floral Ivory",
        description: "Layout elegan klasik dengan bingkai simetris dan kartu akad-resepsi.",
    },
    LayoutInfo {
        key: "invitation-templates.modern-minimalist",
        label: "Modern Minimalis Nordic",
        description: "Layout editorial bersih berfokus pada tipografi tegas dan kartu jadwal.",
    },
    LayoutInfo {
        key: "invitation-templates.adat-nusantara",
        label: "Adat Nusantara Tradisional",
        description: "Layout bernuansa budaya Indonesia dengan bingkai aksen hangat dan salam adat.",
    },
    LayoutInfo {
        key: "invitation-templates.rustic-garden",
        label: "Rustic Botanical Outdoor",
        description: "Layout natural bernuansa taman outdoor yang hangat dan lapang.",
    },
    LayoutInfo {
        key: "invitation-templates.kampung-bahagia-quest",
        label: "Kampung Bahagia Quest",
        description: "Layout interaktif bergaya desa Nusantara 16-bit dengan peta landmark dan modal RPG.",
    },
];

#[derive(Clone, Debug, Serialize)]
pub struct ColorRecommendation {
    pub mood: String,
    pub reason: String,
    pub blade_path: String,
    pub layout_label: String,
    pub category_slug: String,
    pub theme_config: ThemeConfig,
}

#[derive(Clone, Debug, Serialize)]
pub struct PalettePreset {
    pub key: String,
    pub name: String,
    pub mood: String,
    pub blade_path: String,
    pub layout_label: String,
    pub category_slug: String,
    pub distance: f64,
    pub is_close_match: bool,
    pub theme_config: ThemeConfig,
}

fn hex_regex() -> &'static Regex {
    static RE: OnceLock<Regex> = OnceLock::new();
    RE.get_or_init(|| Regex::new(r"^#[0-9A-Fa-f]{6}$").expect("valid regex"))
}

pub fn is_valid_hex(value: &str) -> bool {
    hex_regex().is_match(value.trim())
}

pub fn is_valid_blade_path(path: &str) -> bool {
    LAYOUTS.iter().any(|layout| layout.key == path)
}

pub fn public_thumbnail_url(path: Option<&str>) -> Option<String> {
    let trimmed = path?.trim();
    if trimmed.is_empty() {
        return None;
    }
    if trimmed.starts_with("http://") || trimmed.starts_with("https://") || trimmed.starts_with('/') {
        Some(trimmed.to_owned())
    } else {
        Some(format!("/storage/{}", trimmed.trim_start_matches('/')))
    }
}

pub fn layout_label(path: &str) -> &str {
    LAYOUTS
        .iter()
        .find(|layout| layout.key == path)
        .map_or(path, |layout| layout.label)
}

pub fn validate_theme_config(input: &ThemeConfig) -> Result<ThemeConfig, Vec<(String, String)>> {
    let mut errors = Vec::new();

    for (field, val, label) in [
        ("primaryColor", &input.primary_color, "Primary Color"),
        ("secondaryColor", &input.secondary_color, "Secondary Color"),
        ("accentColor", &input.accent_color, "Accent Color"),
        ("buttonColor", &input.button_color, "Button Color"),
        ("buttonTextColor", &input.button_text_color, "Button Text Color"),
    ] {
        if !is_valid_hex(val) {
            errors.push((
                format!("themeConfig.{field}"),
                format!("{label} harus berupa kode warna hex 6 digit valid (contoh: #8B5E3C)."),
            ));
        }
    }

    if !FONT_HEADINGS.contains(&input.font_heading.as_str()) {
        errors.push((
            "themeConfig.fontHeading".to_owned(),
            "Font Heading tidak termasuk daftar font yang diizinkan.".to_owned(),
        ));
    }

    if !FONT_BODIES.contains(&input.font_body.as_str()) {
        errors.push((
            "themeConfig.fontBody".to_owned(),
            "Font Body tidak termasuk daftar font yang diizinkan.".to_owned(),
        ));
    }

    if !BUTTON_STYLES.iter().any(|(k, _)| *k == input.button_style) {
        errors.push((
            "themeConfig.buttonStyle".to_owned(),
            "Button Style harus salah satu dari: rounded, pill, atau square.".to_owned(),
        ));
    }

    if !BACKGROUND_PATTERNS.iter().any(|(k, _)| *k == input.background_pattern) {
        errors.push((
            "themeConfig.backgroundPattern".to_owned(),
            "Background Pattern tidak valid.".to_owned(),
        ));
    }

    if !SECTION_DIVIDERS.iter().any(|(k, _)| *k == input.section_divider) {
        errors.push((
            "themeConfig.sectionDivider".to_owned(),
            "Section Divider tidak valid.".to_owned(),
        ));
    }

    if !errors.is_empty() {
        return Err(errors);
    }

    Ok(ThemeConfig {
        primary_color: input.primary_color.trim().to_ascii_uppercase(),
        secondary_color: input.secondary_color.trim().to_ascii_uppercase(),
        accent_color: input.accent_color.trim().to_ascii_uppercase(),
        font_heading: input.font_heading.clone(),
        font_body: input.font_body.clone(),
        background_pattern: input.background_pattern.clone(),
        button_style: input.button_style.clone(),
        button_color: input.button_color.trim().to_ascii_uppercase(),
        button_text_color: input.button_text_color.trim().to_ascii_uppercase(),
        section_divider: input.section_divider.clone(),
    })
}

pub fn parse_json_and_validate(raw: &str) -> Result<ThemeConfig, String> {
    let parsed: ThemeConfig = serde_json::from_str(raw).map_err(|_| {
        "Format JSON theme_config tidak valid. Pastikan seluruh 10 properti dan tanda kutip ganda benar.".to_owned()
    })?;

    validate_theme_config(&parsed).map_err(|errs| errs.into_iter().map(|(_, msg)| msg).collect::<Vec<_>>().join(" "))
}

pub fn resolve_for_render(config: &ThemeConfig) -> ThemeConfig {
    let def = ThemeConfig::default();

    ThemeConfig {
        primary_color: pick_hex(&config.primary_color, &def.primary_color),
        secondary_color: pick_hex(&config.secondary_color, &def.secondary_color),
        accent_color: pick_hex(&config.accent_color, &def.accent_color),
        font_heading: if FONT_HEADINGS.contains(&config.font_heading.as_str()) {
            config.font_heading.clone()
        } else {
            def.font_heading
        },
        font_body: if FONT_BODIES.contains(&config.font_body.as_str()) {
            config.font_body.clone()
        } else {
            def.font_body
        },
        background_pattern: if BACKGROUND_PATTERNS.iter().any(|(k, _)| *k == config.background_pattern) {
            config.background_pattern.clone()
        } else {
            def.background_pattern
        },
        button_style: if BUTTON_STYLES.iter().any(|(k, _)| *k == config.button_style) {
            config.button_style.clone()
        } else {
            def.button_style
        },
        button_color: pick_hex(&config.button_color, &def.button_color),
        button_text_color: pick_hex(&config.button_text_color, &def.button_text_color),
        section_divider: if SECTION_DIVIDERS.iter().any(|(k, _)| *k == config.section_divider) {
            config.section_divider.clone()
        } else {
            def.section_divider
        },
    }
}

pub fn button_border_radius(config: &ThemeConfig) -> &'static str {
    match config.button_style.as_str() {
        "pill" => "9999px",
        "square" => "6px",
        _ => "12px",
    }
}

pub fn css_variables_declaration(config: &ThemeConfig) -> String {
    let resolved = resolve_for_render(config);
    let radius = button_border_radius(&resolved);
    let heading_fallback = if matches!(resolved.font_heading.as_str(), "VT323" | "Silkscreen") {
        "monospace"
    } else {
        "Georgia, serif"
    };
    let font_heading = format!("'{}', {heading_fallback}", resolved.font_heading);
    let font_body = format!("'{}', sans-serif", resolved.font_body);

    [
        format!("--color-primary: {};", resolved.primary_color),
        format!("--color-secondary: {};", resolved.secondary_color),
        format!("--color-accent: {};", resolved.accent_color),
        format!("--color-button: {};", resolved.button_color),
        format!("--color-button-text: {};", resolved.button_text_color),
        format!("--button-radius: {radius};"),
        format!("--font-heading: {font_heading};"),
        format!("--font-body: {font_body};"),
        format!("--inv-primary: {};", resolved.primary_color),
        format!("--inv-secondary: {};", resolved.secondary_color),
        format!("--inv-accent: {};", resolved.accent_color),
        format!("--inv-btn-bg: {};", resolved.button_color),
        format!("--inv-btn-text: {};", resolved.button_text_color),
        format!("--inv-btn-radius: {radius};"),
        format!("--inv-font-heading: {font_heading};"),
        format!("--inv-font-body: {font_body};"),
    ]
    .join("\n")
}

pub fn pattern_css(config: &ThemeConfig) -> String {
    let accent = &config.accent_color;
    match config.background_pattern.as_str() {
        "minimal-dots" => format!(
            "background-image: radial-gradient({accent}26 1.25px, transparent 1.25px); background-size: 20px 20px;"
        ),
        "floral-01" => format!(
            "background-image: radial-gradient(circle at 20% 20%, {accent}22 0, transparent 45%), radial-gradient(circle at 80% 70%, {accent}22 0, transparent 45%);"
        ),
        "batik-01" => format!(
            "background-image: linear-gradient(45deg, {accent}14 25%, transparent 25%), linear-gradient(-45deg, {accent}14 25%, transparent 25%); background-size: 28px 28px;"
        ),
        "botanical-01" => format!(
            "background-image: radial-gradient(ellipse at top right, {accent}26, transparent 55%), radial-gradient(ellipse at bottom left, {accent}1C, transparent 55%);"
        ),
        "pixel-village" => format!(
            "background-image: linear-gradient(90deg, {accent}1A 1px, transparent 1px), linear-gradient(180deg, {accent}1A 1px, transparent 1px); background-size: 16px 16px;"
        ),
        _ => String::new(),
    }
}

pub fn google_fonts_url(config: &ThemeConfig) -> String {
    build_google_fonts_url(&[config.font_heading.as_str(), config.font_body.as_str()])
}

pub fn all_allowed_fonts_url() -> String {
    let mut all = Vec::with_capacity(FONT_HEADINGS.len() + FONT_BODIES.len());
    all.extend_from_slice(FONT_HEADINGS);
    all.extend_from_slice(FONT_BODIES);
    build_google_fonts_url(&all)
}

pub fn suggest_template_for_primary_color(hex: &str) -> ColorRecommendation {
    let primary = pick_hex(hex, "#8B5E3C");
    let (r, g, b) = hex_to_rgb(&primary);
    let (h, s, l) = rgb_to_hsl(r, g, b);
    let style = classify_color_mood(h, s, l);

    let secondary_hue = if s < 12.0 { 220.0 } else { h };
    let secondary_sat = if s < 12.0 { 18.0 } else { (s * 0.42).clamp(18.0, 48.0) };
    let secondary_color = hsl_to_hex(secondary_hue, secondary_sat, 95.0);

    let is_deep_royal = s >= 22.0 && (195.0..=265.0).contains(&h) && l <= 42.0;
    let accent_color = if is_deep_royal {
        "#D4AF37".to_owned()
    } else if s < 12.0 {
        "#C5A059".to_owned()
    } else {
        let accent_hue = (h + 28.0).rem_euclid(360.0);
        let accent_sat = (s * 0.72).clamp(40.0, 72.0);
        let accent_light = if l > 65.0 { 48.0 } else { 58.0 };
        hsl_to_hex(accent_hue, accent_sat, accent_light)
    };

    let button_color = if l > 72.0 {
        hsl_to_hex(h, s.max(35.0), 38.0)
    } else {
        primary.clone()
    };
    let button_text_color = contrast_text_color(&button_color);

    let theme_config = resolve_for_render(&ThemeConfig {
        primary_color: primary,
        secondary_color,
        accent_color,
        button_color,
        button_text_color,
        font_heading: style.font_heading.to_owned(),
        font_body: style.font_body.to_owned(),
        button_style: style.button_style.to_owned(),
        background_pattern: style.background_pattern.to_owned(),
        section_divider: style.section_divider.to_owned(),
    });

    ColorRecommendation {
        mood: style.mood.to_owned(),
        reason: style.reason.to_owned(),
        blade_path: style.blade_path.to_owned(),
        layout_label: layout_label(style.blade_path).to_owned(),
        category_slug: style.category_slug.to_owned(),
        theme_config,
    }
}

pub fn curated_palette_presets(active_primary_hex: Option<&str>) -> Vec<PalettePreset> {
    let target_rgb = active_primary_hex.map(|hex| hex_to_rgb(&pick_hex(hex, "#8B5E3C")));

    let raw = [
        (
            "ivory-klasik",
            "Ivory Klasik Hangat",
            "Klasik Floral",
            "invitation-templates.classic-floral",
            "klasik",
            ThemeConfig {
                primary_color: "#8B5E3C".into(),
                secondary_color: "#F5E6D3".into(),
                accent_color: "#D4A574".into(),
                button_color: "#8B5E3C".into(),
                button_text_color: "#FFFFFF".into(),
                font_heading: "Playfair Display".into(),
                font_body: "Lexend Deca".into(),
                button_style: "rounded".into(),
                background_pattern: "floral-01".into(),
                section_divider: "wave".into(),
            },
        ),
        (
            "sage-botanical",
            "Sage Botanical Garden",
            "Rustic Garden",
            "invitation-templates.rustic-garden",
            "floral",
            ThemeConfig {
                primary_color: "#3F624D".into(),
                secondary_color: "#ECFDF5".into(),
                accent_color: "#84A98C".into(),
                button_color: "#3F624D".into(),
                button_text_color: "#FFFFFF".into(),
                font_heading: "Cormorant Garamond".into(),
                font_body: "Lato".into(),
                button_style: "pill".into(),
                background_pattern: "botanical-01".into(),
                section_divider: "curve".into(),
            },
        ),
        (
            "royal-navy-gold",
            "Royal Navy & Gold",
            "Royal & Adat",
            "invitation-templates.adat-nusantara",
            "adat-tradisional",
            ThemeConfig {
                primary_color: "#1E3A8A".into(),
                secondary_color: "#EFF6FF".into(),
                accent_color: "#D4AF37".into(),
                button_color: "#1E3A8A".into(),
                button_text_color: "#FFFFFF".into(),
                font_heading: "Cormorant Garamond".into(),
                font_body: "Lexend Deca".into(),
                button_style: "rounded".into(),
                background_pattern: "batik-01".into(),
                section_divider: "arch".into(),
            },
        ),
        (
            "dusty-rose",
            "Dusty Rose Romantis",
            "Floral Romantis",
            "invitation-templates.classic-floral",
            "floral",
            ThemeConfig {
                primary_color: "#9D4E68".into(),
                secondary_color: "#FDF2F5".into(),
                accent_color: "#E0A3B2".into(),
                button_color: "#9D4E68".into(),
                button_text_color: "#FFFFFF".into(),
                font_heading: "Playfair Display".into(),
                font_body: "Plus Jakarta Sans".into(),
                button_style: "pill".into(),
                background_pattern: "floral-01".into(),
                section_divider: "wave".into(),
            },
        ),
        (
            "maroon-nusantara",
            "Marun Emas Nusantara",
            "Adat Tradisional",
            "invitation-templates.adat-nusantara",
            "adat-tradisional",
            ThemeConfig {
                primary_color: "#7C2D12".into(),
                secondary_color: "#FFFBEB".into(),
                accent_color: "#D97706".into(),
                button_color: "#7C2D12".into(),
                button_text_color: "#FFFFFF".into(),
                font_heading: "Merriweather".into(),
                font_body: "Lexend Deca".into(),
                button_style: "rounded".into(),
                background_pattern: "batik-01".into(),
                section_divider: "arch".into(),
            },
        ),
        (
            "nordic-slate",
            "Minimalis Nordic Slate",
            "Modern Minimalis",
            "invitation-templates.modern-minimalist",
            "minimalis",
            ThemeConfig {
                primary_color: "#1E293B".into(),
                secondary_color: "#F8FAFC".into(),
                accent_color: "#64748B".into(),
                button_color: "#1E293B".into(),
                button_text_color: "#FFFFFF".into(),
                font_heading: "Lexend Deca".into(),
                font_body: "Inter".into(),
                button_style: "square".into(),
                background_pattern: "minimal-dots".into(),
                section_divider: "none".into(),
            },
        ),
    ];

    let mut presets: Vec<PalettePreset> = raw
        .into_iter()
        .map(|(key, name, mood, blade_path, category_slug, cfg)| {
            let preset_rgb = hex_to_rgb(&cfg.primary_color);
            let distance = target_rgb.map(|target| rgb_distance(target, preset_rgb)).unwrap_or(0.0);
            let rounded = (distance * 10.0).round() / 10.0;

            PalettePreset {
                key: key.to_owned(),
                name: name.to_owned(),
                mood: mood.to_owned(),
                blade_path: blade_path.to_owned(),
                layout_label: layout_label(blade_path).to_owned(),
                category_slug: category_slug.to_owned(),
                distance: rounded,
                is_close_match: target_rgb.is_some() && rounded <= 115.0,
                theme_config: resolve_for_render(&cfg),
            }
        })
        .collect();

    if target_rgb.is_some() {
        presets.sort_by(|a, b| a.distance.total_cmp(&b.distance));
    }

    presets
}

struct MoodClassification {
    mood: &'static str,
    reason: &'static str,
    blade_path: &'static str,
    category_slug: &'static str,
    font_heading: &'static str,
    font_body: &'static str,
    button_style: &'static str,
    background_pattern: &'static str,
    section_divider: &'static str,
}

fn classify_color_mood(h: f64, s: f64, l: f64) -> MoodClassification {
    if s < 16.0 || ((195.0..=235.0).contains(&h) && s <= 38.0) {
        return MoodClassification {
            mood: "Modern Minimalis",
            reason: "Warna netral/slate bersih paling serasi dengan tata letak editorial minimalis dan garis modern.",
            blade_path: "invitation-templates.modern-minimalist",
            category_slug: "minimalis",
            font_heading: "Lexend Deca",
            font_body: "Plus Jakarta Sans",
            button_style: "square",
            background_pattern: "minimal-dots",
            section_divider: "none",
        };
    }

    if (78.0..=175.0).contains(&h) {
        return MoodClassification {
            mood: "Rustic Botanical Natural",
            reason: "Nuansa hijau alam selaras dengan motif daun botanical dan tipografi serif yang lapang.",
            blade_path: "invitation-templates.rustic-garden",
            category_slug: "floral",
            font_heading: "Cormorant Garamond",
            font_body: "Lato",
            button_style: "pill",
            background_pattern: "botanical-01",
            section_divider: "curve",
        };
    }

    if (h <= 46.0 && l <= 40.0) || (h >= 340.0 && l <= 42.0) || ((210.0..=255.0).contains(&h) && l <= 44.0) {
        return MoodClassification {
            mood: "Adat Nusantara & Royal",
            reason: "Warna tegas dan pekat berpadu harmonis dengan aksen emas, ornamen Nusantara, dan bingkai lengkung.",
            blade_path: "invitation-templates.adat-nusantara",
            category_slug: "adat-tradisional",
            font_heading: "Cormorant Garamond",
            font_body: "Lexend Deca",
            button_style: "rounded",
            background_pattern: "batik-01",
            section_divider: "arch",
        };
    }

    let is_warm_classic = (20.0..=55.0).contains(&h);
    MoodClassification {
        mood: if is_warm_classic {
            "Klasik Elegan Hangat"
        } else {
            "Klasik Floral Romantis"
        },
        reason: "Palet hangat & romantis sangat cocok dengan bingkai simetris klasik, motif floral, dan divider gelombang.",
        blade_path: "invitation-templates.classic-floral",
        category_slug: if is_warm_classic { "klasik" } else { "floral" },
        font_heading: "Playfair Display",
        font_body: "Lexend Deca",
        button_style: "rounded",
        background_pattern: "floral-01",
        section_divider: "wave",
    }
}

fn pick_hex(hex: &str, fallback: &str) -> String {
    let trimmed = hex.trim();
    if is_valid_hex(trimmed) {
        trimmed.to_ascii_uppercase()
    } else {
        fallback.to_owned()
    }
}

fn build_google_fonts_url(fonts: &[&str]) -> String {
    let mut seen = Vec::new();
    let mut parts = Vec::new();
    for font in fonts {
        let trimmed = font.trim();
        if trimmed.is_empty() || seen.contains(&trimmed) {
            continue;
        }
        seen.push(trimmed);
        let encoded = trimmed.replace(' ', "+");
        let spec = match trimmed {
            "VT323" => format!("family={encoded}"),
            "Silkscreen" => format!("family={encoded}:wght@400;700"),
            _ => format!("family={encoded}:ital,wght@0,400;0,600;0,700;1,400"),
        };
        parts.push(spec);
    }

    format!("https://fonts.googleapis.com/css2?{}&display=swap", parts.join("&"))
}

fn hex_to_rgb(hex: &str) -> (u8, u8, u8) {
    let clean = hex.trim().trim_start_matches('#');
    let r = u8::from_str_radix(clean.get(0..2).unwrap_or("8B"), 16).unwrap_or(0x8B);
    let g = u8::from_str_radix(clean.get(2..4).unwrap_or("5E"), 16).unwrap_or(0x5E);
    let b = u8::from_str_radix(clean.get(4..6).unwrap_or("3C"), 16).unwrap_or(0x3C);
    (r, g, b)
}

fn rgb_to_hsl(r: u8, g: u8, b: u8) -> (f64, f64, f64) {
    let rf = f64::from(r) / 255.0;
    let gf = f64::from(g) / 255.0;
    let bf = f64::from(b) / 255.0;

    let max = rf.max(gf).max(bf);
    let min = rf.min(gf).min(bf);
    let l = (max + min) / 2.0;
    let d = max - min;

    if d == 0.0 {
        return (0.0, 0.0, l * 100.0);
    }

    let s = if l > 0.5 {
        d / (2.0 - max - min)
    } else {
        d / (max + min)
    };

    let h = if (max - rf).abs() < f64::EPSILON {
        (gf - bf) / d + if gf < bf { 6.0 } else { 0.0 }
    } else if (max - gf).abs() < f64::EPSILON {
        (bf - rf) / d + 2.0
    } else {
        (rf - gf) / d + 4.0
    };

    ((h / 6.0) * 360.0, s * 100.0, l * 100.0)
}

fn hsl_to_hex(h: f64, s: f64, l: f64) -> String {
    let h_norm = h.rem_euclid(360.0) / 360.0;
    let s_norm = s.clamp(0.0, 100.0) / 100.0;
    let l_norm = l.clamp(0.0, 100.0) / 100.0;

    if s_norm == 0.0 {
        let gray = (l_norm * 255.0).round() as u8;
        return format!("#{gray:02X}{gray:02X}{gray:02X}");
    }

    let q = if l_norm < 0.5 {
        l_norm * (1.0 + s_norm)
    } else {
        l_norm + s_norm - (l_norm * s_norm)
    };
    let p = 2.0 * l_norm - q;

    let r = (hue_to_channel(p, q, h_norm + 1.0 / 3.0) * 255.0).round() as u8;
    let g = (hue_to_channel(p, q, h_norm) * 255.0).round() as u8;
    let b = (hue_to_channel(p, q, h_norm - 1.0 / 3.0) * 255.0).round() as u8;

    format!("#{r:02X}{g:02X}{b:02X}")
}

fn hue_to_channel(p: f64, q: f64, mut t: f64) -> f64 {
    if t < 0.0 {
        t += 1.0;
    }
    if t > 1.0 {
        t -= 1.0;
    }
    if t < 1.0 / 6.0 {
        return p + (q - p) * 6.0 * t;
    }
    if t < 0.5 {
        return q;
    }
    if t < 2.0 / 3.0 {
        return p + (q - p) * (2.0 / 3.0 - t) * 6.0;
    }
    p
}

fn contrast_text_color(hex_bg: &str) -> String {
    let (r, g, b) = hex_to_rgb(hex_bg);
    let luminance = (0.299 * f64::from(r) + 0.587 * f64::from(g) + 0.114 * f64::from(b)) / 255.0;
    if luminance > 0.62 {
        "#080C1A".to_owned()
    } else {
        "#FFFFFF".to_owned()
    }
}

fn rgb_distance(a: (u8, u8, u8), b: (u8, u8, u8)) -> f64 {
    let dr = f64::from(a.0) - f64::from(b.0);
    let dg = f64::from(a.1) - f64::from(b.1);
    let db = f64::from(a.2) - f64::from(b.2);
    (dr * dr + dg * dg + db * db).sqrt()
}
