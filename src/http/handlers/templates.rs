use laravel::prelude::*;
use laravel::view::View;
use serde::Serialize;

use crate::models::{Category, QuestGreetingLine, Template, ThemeConfig, User};
use crate::services::{invitation as invitation_service, subscription, theme_config};

#[derive(Serialize)]
struct CategoryTabView {
    id: i64,
    name: String,
    slug: String,
    icon: Option<String>,
    templates_count: usize,
}

#[derive(Serialize)]
struct CatalogTemplateView {
    id: i64,
    category_id: i64,
    category_name: String,
    category_slug: String,
    name: String,
    slug: String,
    template_key: String,
    blade_path: String,
    is_premium: bool,
    is_locked: bool,
    thumbnail_url: Option<String>,
    theme_config: ThemeConfig,
}

#[laravel::query]
pub struct TemplateCatalogQuery {
    #[default = "all".to_owned()]
    category: String,
    #[default = "all".to_owned()]
    tier: String,
    #[default]
    q: String,
}

#[laravel::query]
pub struct TemplatePreviewQuery {
    #[default = "desktop".to_owned()]
    viewport: String,
}

pub async fn index(user: Authenticated<User>, Query(filters): Query<TemplateCatalogQuery>) -> laravel::Result<View> {
    let quota = subscription::get_quota_summary(&user, None).await?;
    let can_use_premium = subscription::can_use_template(&user, true).await?;

    let active_categories = Category::query()
        .filter(Category::is_active.eq(true))
        .order_by(Category::sort_order)
        .order_by(Category::name)
        .get()
        .await?;

    let active_templates = Template::query()
        .filter(Template::is_active.eq(true))
        .order_by(Template::is_premium)
        .order_by(Template::id)
        .get()
        .await?;

    let visible_templates: Vec<Template> = active_templates
        .into_iter()
        .filter(|tpl| active_categories.iter().any(|c| c.id == tpl.category_id))
        .collect();

    let total_count = visible_templates.len();
    let free_count = visible_templates.iter().filter(|t| !t.is_premium).count();
    let premium_count = visible_templates.iter().filter(|t| t.is_premium).count();

    let category_tabs: Vec<CategoryTabView> = active_categories
        .iter()
        .map(|cat| CategoryTabView {
            id: cat.id,
            name: cat.name.clone(),
            slug: cat.slug.clone(),
            icon: cat.icon.clone(),
            templates_count: visible_templates.iter().filter(|tpl| tpl.category_id == cat.id).count(),
        })
        .collect();

    let category_filter = filters.category.trim().to_owned();
    let tier_filter = filters.tier.trim().to_ascii_lowercase();
    let search_lower = filters.q.trim().to_ascii_lowercase();

    let items: Vec<CatalogTemplateView> = visible_templates
        .into_iter()
        .filter(|tpl| {
            if category_filter.is_empty() || category_filter == "all" {
                return true;
            }
            if let Ok(cat_id) = category_filter.parse::<i64>() {
                return tpl.category_id == cat_id;
            }
            active_categories
                .iter()
                .find(|c| c.id == tpl.category_id)
                .is_some_and(|c| c.slug == category_filter)
        })
        .filter(|tpl| match tier_filter.as_str() {
            "free" => !tpl.is_premium,
            "premium" => tpl.is_premium,
            _ => true,
        })
        .filter(|tpl| {
            if search_lower.is_empty() {
                return true;
            }
            let cat_name = active_categories
                .iter()
                .find(|c| c.id == tpl.category_id)
                .map(|c| c.name.as_str())
                .unwrap_or_default();

            tpl.name.to_ascii_lowercase().contains(&search_lower)
                || tpl.slug.to_ascii_lowercase().contains(&search_lower)
                || tpl.template_key.to_ascii_lowercase().contains(&search_lower)
                || cat_name.to_ascii_lowercase().contains(&search_lower)
        })
        .map(|tpl| {
            let cat = active_categories.iter().find(|c| c.id == tpl.category_id);
            let category_name = cat.map_or_else(|| "Koleksi".to_owned(), |c| c.name.clone());
            let category_slug = cat.map_or_else(String::new, |c| c.slug.clone());
            let is_locked = tpl.is_premium && !can_use_premium;
            let thumbnail_url = theme_config::public_thumbnail_url(tpl.thumbnail_path.as_deref());

            CatalogTemplateView {
                id: tpl.id,
                category_id: tpl.category_id,
                category_name,
                category_slug,
                name: tpl.name,
                slug: tpl.slug,
                template_key: tpl.template_key,
                blade_path: tpl.blade_path,
                is_premium: tpl.is_premium,
                is_locked,
                thumbnail_url,
                theme_config: theme_config::resolve_for_render(&tpl.theme_config),
            }
        })
        .collect();

    Ok(view(
        "templates.index",
        data! {
            templates => items,
            categories => category_tabs,
            total_count,
            free_count,
            premium_count,
            category_filter,
            tier_filter,
            search_query => filters.q,
            quota,
            can_use_premium,
        },
    ))
}

pub async fn preview(
    user: Authenticated<User>,
    Params(slug): Params<String>,
    Query(query): Query<TemplatePreviewQuery>,
) -> laravel::Result<View> {
    let template = Template::first_where(Template::slug.eq(&slug)).await?.or_abort(404)?;

    if !invitation_service::is_template_visible_to_user(&template, Some(&user)).await? {
        laravel::abort!(404, "Template tidak ditemukan atau sedang nonaktif.");
    }

    let category = Category::find(template.category_id).await?;
    let quota = subscription::get_quota_summary(&user, None).await?;
    let can_use_premium = subscription::can_use_template(&user, true).await?;
    let is_locked = template.is_premium && !can_use_premium;
    let can_select = !is_locked && !quota.limit_reached;

    let viewport = if query.viewport.eq_ignore_ascii_case("mobile") {
        "mobile"
    } else {
        "desktop"
    };

    let resolved_theme = theme_config::resolve_for_render(&template.theme_config);
    let dummy = invitation_service::dummy_invitation_data();

    Ok(view(
        "templates.preview",
        data! {
            template,
            category,
            theme_config => resolved_theme,
            viewport,
            quota,
            can_use_premium,
            is_locked,
            can_select,
            dummy_data => dummy,
        },
    ))
}

pub async fn render(user: Authenticated<User>, Params(slug): Params<String>) -> laravel::Result<View> {
    let template = Template::first_where(Template::slug.eq(&slug)).await?.or_abort(404)?;

    if !invitation_service::is_template_visible_to_user(&template, Some(&user)).await? {
        laravel::abort!(404, "Template tidak tersedia.");
    }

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
            music_youtube_id => None::<String>,
            quest_greeting_audio_url => None::<String>,
            quest_greeting_script => Vec::<QuestGreetingLine>::new(),
            page_title => "Pratinjau Template",
            og_description => "Pratinjau tema undangan digital BWA Invitees.",
            og_image => None::<String>,
        },
    ))
}
