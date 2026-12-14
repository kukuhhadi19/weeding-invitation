use laravel::model::{create, update};
use laravel::prelude::*;
use laravel::validation::invalid;
use laravel::view::View;
use serde::Serialize;

use crate::models::{Category, Template};

#[derive(Serialize)]
struct CategoryRowView {
    id: i64,
    name: String,
    slug: String,
    icon: Option<String>,
    description: Option<String>,
    is_active: bool,
    sort_order: i32,
    templates_count: usize,
    active_templates_count: usize,
}

#[laravel::input]
#[validate(authenticated)]
pub struct CategoryForm {
    #[validate(required, min_length(2), max_length(100))]
    name: String,
    #[serde(default)]
    slug: Option<String>,
    #[serde(default)]
    icon: Option<String>,
    #[serde(default)]
    description: Option<String>,
    #[serde(default)]
    is_active: bool,
    #[serde(default)]
    sort_order: Option<i32>,
}

pub async fn index() -> laravel::Result<View> {
    let categories_db = Category::query()
        .order_by(Category::sort_order)
        .order_by(Category::name)
        .get()
        .await?;

    let templates_db = Template::all().await?;

    let rows: Vec<CategoryRowView> = categories_db
        .into_iter()
        .map(|cat| {
            let templates_count = templates_db.iter().filter(|t| t.category_id == cat.id).count();
            let active_templates_count = templates_db
                .iter()
                .filter(|t| t.category_id == cat.id && t.is_active)
                .count();

            CategoryRowView {
                id: cat.id,
                name: cat.name,
                slug: cat.slug,
                icon: cat.icon,
                description: cat.description,
                is_active: cat.is_active,
                sort_order: cat.sort_order,
                templates_count,
                active_templates_count,
            }
        })
        .collect();

    Ok(view("admin.categories", data! { categories => rows }))
}

pub async fn store(Valid(form): Valid<CategoryForm>) -> laravel::Result<Redirect> {
    let raw_slug = form.slug.as_deref().unwrap_or_default();
    let slug_raw = if raw_slug.trim().is_empty() {
        &form.name
    } else {
        raw_slug
    };
    let normalized_slug = slug_raw.trim().ascii().slug();

    if normalized_slug.is_empty() {
        invalid!(slug => "Slug kategori tidak valid.");
    }

    let duplicate = Category::query()
        .filter(Category::slug.eq(&normalized_slug))
        .exists()
        .await?;
    if duplicate {
        invalid!(slug => "Slug kategori sudah digunakan.");
    }

    create!(Category {
        name: form.name.trim(),
        slug: &normalized_slug,
        icon: opt_ref(form.icon.as_deref()),
        description: opt_ref(form.description.as_deref()),
        is_active: form.is_active,
        sort_order: form.sort_order.unwrap_or(0),
    })
    .await?;

    Ok(Redirect::to("/admin/categories").with("status", "Kategori berhasil ditambahkan."))
}

pub async fn update(Params(id): Params<i64>, Valid(form): Valid<CategoryForm>) -> laravel::Result<Redirect> {
    let mut category = Category::find_or_fail(id).await?;

    let raw_slug = form.slug.as_deref().unwrap_or_default();
    let slug_raw = if raw_slug.trim().is_empty() {
        &form.name
    } else {
        raw_slug
    };
    let normalized_slug = slug_raw.trim().ascii().slug();

    if normalized_slug.is_empty() {
        invalid!(slug => "Slug kategori tidak valid.");
    }

    let duplicate = Category::query()
        .filter(Category::slug.eq(&normalized_slug) & Category::id.ne(category.id))
        .exists()
        .await?;
    if duplicate {
        invalid!(slug => "Slug kategori sudah digunakan kategori lain.");
    }

    update!(category {
        name: form.name.trim(),
        slug: &normalized_slug,
        icon: opt_ref(form.icon.as_deref()),
        description: opt_ref(form.description.as_deref()),
        is_active: form.is_active,
        sort_order: form.sort_order.unwrap_or(0),
    })
    .await?;

    Ok(Redirect::to("/admin/categories").with("status", "Kategori berhasil diperbarui."))
}

pub async fn toggle(Params(id): Params<i64>) -> laravel::Result<Redirect> {
    let mut category = Category::find_or_fail(id).await?;
    let next = !category.is_active;

    update!(category { is_active: next }).await?;

    Ok(Redirect::to("/admin/categories").with("status", "Status aktif kategori berhasil diubah."))
}

pub async fn destroy(Params(id): Params<i64>) -> laravel::Result<Redirect> {
    let category = Category::find_or_fail(id).await?;
    let has_templates = Template::query()
        .filter(Template::category_id.eq(category.id))
        .exists()
        .await?;

    if has_templates {
        return Ok(Redirect::to("/admin/categories").with(
            "warning",
            "Kategori tidak dapat dihapus karena masih memiliki template terkait.",
        ));
    }

    category.delete().await?;

    Ok(Redirect::to("/admin/categories").with("status", "Kategori berhasil dihapus."))
}

fn opt_ref(raw: Option<&str>) -> Option<String> {
    let trimmed = raw?.trim();
    if trimmed.is_empty() {
        None
    } else {
        Some(trimmed.to_owned())
    }
}
