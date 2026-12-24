use laravel::http::UploadedFile;
use laravel::model::{create, update};
use laravel::prelude::*;
use laravel::storage;
use laravel::validation::invalid;
use laravel::view::View;
use serde::Serialize;
use serde_json::json;

use crate::models::{Category, Invitation, Template, ThemeConfig};
use crate::services::{invitation as invitation_service, theme_config};

#[derive(Serialize)]
struct AdminTemplateRowView {
    id: i64,
    category_id: i64,
    category_name: String,
    name: String,
    slug: String,
    template_key: String,
    blade_path: String,
    thumbnail_path: Option<String>,
    thumbnail_url: Option<String>,
    is_premium: bool,
    is_active: bool,
    invitations_count: usize,
    theme_config: ThemeConfig,
}

#[laravel::query]
pub struct AdminTemplateQuery {
    #[default = "all".to_owned()]
    status: String,
    #[default = "all".to_owned()]
    tier: String,
    #[default = "all".to_owned()]
    category: String,
    #[default]
    q: String,
}

#[laravel::input]
#[validate(authenticated)]
pub struct PaletteSuggestInput {
    #[serde(default)]
    pub primary_color: Option<String>,
}

#[laravel::input]
#[validate(authenticated)]
pub struct AdminTemplateForm {
    #[validate(required, exists(Category::id))]
    category_id: i64,
    #[validate(required, min_length(2), max_length(120))]
    name: String,
    #[serde(default)]
    slug: Option<String>,
    #[serde(default)]
    template_key: Option<String>,
    #[validate(required)]
    blade_path: String,
    #[serde(default)]
    is_premium: bool,
    #[serde(default)]
    is_active: bool,
    #[validate(image, max_kilobytes(2048))]
    thumbnail: Option<UploadedFile>,
    #[serde(default)]
    primary_color: Option<String>,
    #[serde(default)]
    secondary_color: Option<String>,
    #[serde(default)]
    accent_color: Option<String>,
    #[serde(default)]
    font_heading: Option<String>,
    #[serde(default)]
    font_body: Option<String>,
    #[serde(default)]
    background_pattern: Option<String>,
    #[serde(default)]
    button_style: Option<String>,
    #[serde(default)]
    button_color: Option<String>,
    #[serde(default)]
    button_text_color: Option<String>,
    #[serde(default)]
    section_divider: Option<String>,
}

pub async fn index(Query(filters): Query<AdminTemplateQuery>) -> laravel::Result<View> {
    let categories = Category::query()
        .order_by(Category::sort_order)
        .order_by(Category::name)
        .get()
        .await?;

    let all_templates = Template::query().order_by(Template::id.desc()).get().await?;
    let all_invitations = Invitation::all().await?;

    let total_count = all_templates.len();
    let active_count = all_templates.iter().filter(|t| t.is_active).count();
    let premium_count = all_templates.iter().filter(|t| t.is_premium).count();

    let status_f = filters.status.trim().to_ascii_lowercase();
    let tier_f = filters.tier.trim().to_ascii_lowercase();
    let cat_f = filters.category.trim().to_owned();
    let search_lower = filters.q.trim().to_ascii_lowercase();

    let items: Vec<AdminTemplateRowView> = all_templates
        .into_iter()
        .filter(|t| match status_f.as_str() {
            "active" => t.is_active,
            "inactive" => !t.is_active,
            _ => true,
        })
        .filter(|t| match tier_f.as_str() {
            "free" => !t.is_premium,
            "premium" => t.is_premium,
            _ => true,
        })
        .filter(|t| {
            if cat_f.is_empty() || cat_f == "all" {
                return true;
            }
            cat_f.parse::<i64>().is_ok_and(|cid| t.category_id == cid)
        })
        .filter(|t| {
            if search_lower.is_empty() {
                return true;
            }
            t.name.to_ascii_lowercase().contains(&search_lower)
                || t.slug.to_ascii_lowercase().contains(&search_lower)
                || t.template_key.to_ascii_lowercase().contains(&search_lower)
                || t.blade_path.to_ascii_lowercase().contains(&search_lower)
        })
        .map(|t| {
            let category_name = categories
                .iter()
                .find(|c| c.id == t.category_id)
                .map_or_else(|| "Tanpa Kategori".to_owned(), |c| c.name.clone());
            let invitations_count = all_invitations.iter().filter(|inv| inv.template_id == t.id).count();
            let thumbnail_url = theme_config::public_thumbnail_url(t.thumbnail_path.as_deref());

            AdminTemplateRowView {
                id: t.id,
                category_id: t.category_id,
                category_name,
                name: t.name,
                slug: t.slug,
                template_key: t.template_key,
                blade_path: t.blade_path,
                thumbnail_path: t.thumbnail_path,
                thumbnail_url,
                is_premium: t.is_premium,
                is_active: t.is_active,
                invitations_count,
                theme_config: theme_config::resolve_for_render(&t.theme_config),
            }
        })
        .collect();

    let palettes = theme_config::curated_palette_presets(None);

    Ok(view(
        "admin.templates",
        data! {
            templates => items,
            categories,
            total_count,
            active_count,
            premium_count,
            status_filter => filters.status,
            tier_filter => filters.tier,
            category_filter => filters.category,
            search_query => filters.q,
            layouts => theme_config::LAYOUTS,
            font_headings => theme_config::FONT_HEADINGS,
            font_bodies => theme_config::FONT_BODIES,
            button_styles => theme_config::BUTTON_STYLES,
            background_patterns => theme_config::BACKGROUND_PATTERNS,
            section_dividers => theme_config::SECTION_DIVIDERS,
            palettes,
        },
    ))
}

pub async fn suggest_palette(request: Request) -> laravel::Result<Json<serde_json::Value>> {
    let payload: PaletteSuggestInput = request.json()?;
    let primary = payload.primary_color.as_deref().unwrap_or("#8B5E3C");
    let suggestion = theme_config::suggest_template_for_primary_color(primary);
    let presets = theme_config::curated_palette_presets(Some(primary));

    Ok(Json(json!({
        "suggestion": suggestion,
        "presets": presets,
    })))
}

pub async fn store(Valid(form): Valid<AdminTemplateForm>) -> laravel::Result<Redirect> {
    if !theme_config::is_valid_blade_path(&form.blade_path) {
        invalid!(blade_path => "Layout template yang dipilih tidak valid.");
    }

    let normalized_slug = normalize_slug_or_name(form.slug.as_deref().unwrap_or_default(), &form.name);
    let normalized_key = normalize_template_key(form.template_key.as_deref().unwrap_or_default(), &normalized_slug);

    if normalized_slug.is_empty() {
        invalid!(slug => "Slug template tidak valid.");
    }

    if Template::query()
        .filter(Template::slug.eq(&normalized_slug))
        .exists()
        .await?
    {
        invalid!(slug => "Slug template sudah digunakan.");
    }

    if Template::query()
        .filter(Template::template_key.eq(&normalized_key))
        .exists()
        .await?
    {
        invalid!(template_key => "Template key sudah digunakan.");
    }

    let thumbnail_path = match form.thumbnail {
        Some(ref file) => Some(file.store("templates/thumbnails").disk("public").await?),
        None => None,
    };

    let theme_cfg = build_theme_config_from_form(&form);

    create!(Template {
        category_id: form.category_id,
        name: form.name.trim(),
        slug: &normalized_slug,
        template_key: &normalized_key,
        thumbnail_path: thumbnail_path,
        blade_path: form.blade_path.trim(),
        is_premium: form.is_premium,
        is_active: form.is_active,
        theme_config: theme_cfg,
    })
    .await?;

    Ok(Redirect::to("/admin/templates").with("status", "Template studio berhasil disimpan."))
}

pub async fn update(Params(id): Params<i64>, Valid(form): Valid<AdminTemplateForm>) -> laravel::Result<Redirect> {
    let mut template = Template::find_or_fail(id).await?;

    if !theme_config::is_valid_blade_path(&form.blade_path) {
        invalid!(blade_path => "Layout template yang dipilih tidak valid.");
    }

    let normalized_slug = normalize_slug_or_name(form.slug.as_deref().unwrap_or_default(), &form.name);
    let normalized_key = normalize_template_key(form.template_key.as_deref().unwrap_or_default(), &normalized_slug);

    if normalized_slug.is_empty() {
        invalid!(slug => "Slug template tidak valid.");
    }

    if Template::query()
        .filter(Template::slug.eq(&normalized_slug) & Template::id.ne(template.id))
        .exists()
        .await?
    {
        invalid!(slug => "Slug template sudah digunakan template lain.");
    }

    if Template::query()
        .filter(Template::template_key.eq(&normalized_key) & Template::id.ne(template.id))
        .exists()
        .await?
    {
        invalid!(template_key => "Template key sudah digunakan template lain.");
    }

    let mut next_thumb = template.thumbnail_path.clone();
    if let Some(ref file) = form.thumbnail {
        if let Some(ref old_path) = template.thumbnail_path
            && !old_path.starts_with('/')
            && !old_path.starts_with("http://")
            && !old_path.starts_with("https://")
            && let Ok(disk) = storage::disk("public")
        {
            let _ = disk.delete(old_path).await;
        }
        next_thumb = Some(file.store("templates/thumbnails").disk("public").await?);
    }

    let theme_cfg = build_theme_config_from_form(&form);

    update!(template {
        category_id: form.category_id,
        name: form.name.trim(),
        slug: &normalized_slug,
        template_key: &normalized_key,
        thumbnail_path: next_thumb,
        blade_path: form.blade_path.trim(),
        is_premium: form.is_premium,
        is_active: form.is_active,
        theme_config: theme_cfg,
    })
    .await?;

    Ok(Redirect::to("/admin/templates").with("status", "Perubahan template berhasil disimpan."))
}

pub async fn toggle(Params(id): Params<i64>) -> laravel::Result<Redirect> {
    let mut template = Template::find_or_fail(id).await?;
    let next = !template.is_active;
    update!(template { is_active: next }).await?;

    Ok(Redirect::to("/admin/templates").with("status", "Status aktif template diperbarui."))
}

pub async fn destroy(Params(id): Params<i64>) -> laravel::Result<Redirect> {
    let template = Template::find_or_fail(id).await?;
    let in_use = Invitation::query()
        .filter(Invitation::template_id.eq(template.id))
        .exists()
        .await?;

    if in_use {
        return Ok(Redirect::to("/admin/templates").with(
            "warning",
            "Template tidak dapat dihapus karena sedang digunakan oleh undangan aktif/draft.",
        ));
    }

    if let Some(ref thumb) = template.thumbnail_path
        && !thumb.starts_with('/')
        && !thumb.starts_with("http://")
        && !thumb.starts_with("https://")
        && let Ok(disk) = storage::disk("public")
    {
        let _ = disk.delete(thumb).await;
    }

    template.delete().await?;

    Ok(Redirect::to("/admin/templates").with("status", "Template berhasil dihapus."))
}

pub async fn preview(Params(id): Params<i64>) -> laravel::Result<View> {
    let template = Template::find_or_fail(id).await?;
    if !theme_config::is_valid_blade_path(&template.blade_path) {
        laravel::abort!(404, "Template rendering tidak valid.");
    }

    let resolved_theme = theme_config::resolve_for_render(&template.theme_config);
    let data = invitation_service::dummy_invitation_data();
    let css_vars = theme_config::css_variables_declaration(&resolved_theme);
    let pattern_css = theme_config::pattern_css(&resolved_theme);
    let google_fonts_url = theme_config::google_fonts_url(&resolved_theme);

    Ok(view(
        &template.blade_path,
        data! {
            template,
            theme_config => resolved_theme,
            css_vars,
            pattern_css,
            google_fonts_url,
            data,
            is_public_view => false,
            show_watermark => false,
            music_enabled => false,
            music_url => None::<String>,
            page_title => "Pratinjau Studio Admin",
            og_description => "Pratinjau tema undangan digital Admin Studio.",
            og_image => None::<String>,
        },
    ))
}

fn normalize_slug_or_name(slug: &str, name: &str) -> String {
    let source = if slug.trim().is_empty() { name } else { slug };
    source.trim().ascii().slug()
}

fn normalize_template_key(key: &str, fallback_slug: &str) -> String {
    let trimmed = key.trim();
    if trimmed.is_empty() {
        return fallback_slug.to_owned();
    }
    trimmed.ascii().slug()
}

fn build_theme_config_from_form(form: &AdminTemplateForm) -> ThemeConfig {
    theme_config::resolve_for_render(&ThemeConfig {
        primary_color: form.primary_color.clone().unwrap_or_default(),
        secondary_color: form.secondary_color.clone().unwrap_or_default(),
        accent_color: form.accent_color.clone().unwrap_or_default(),
        font_heading: form.font_heading.clone().unwrap_or_default(),
        font_body: form.font_body.clone().unwrap_or_default(),
        background_pattern: form.background_pattern.clone().unwrap_or_default(),
        button_style: form.button_style.clone().unwrap_or_default(),
        button_color: form.button_color.clone().unwrap_or_default(),
        button_text_color: form.button_text_color.clone().unwrap_or_default(),
        section_divider: form.section_divider.clone().unwrap_or_default(),
    })
}
