use laravel::db;
use laravel::model::{BelongsTo, Faker, HasMany, IntoCreate, create, factory, model};
use laravel::time::Timestamp;
use serde::{Deserialize, Serialize};

use crate::models::{Category, Invitation};

#[derive(Clone, Debug, PartialEq, Eq, Serialize, Deserialize, db::Json)]
#[serde(rename_all = "camelCase")]
pub struct ThemeConfig {
    pub primary_color: String,
    pub secondary_color: String,
    pub accent_color: String,
    pub font_heading: String,
    pub font_body: String,
    pub background_pattern: String,
    pub button_style: String,
    pub button_color: String,
    pub button_text_color: String,
    pub section_divider: String,
}

impl Default for ThemeConfig {
    fn default() -> Self {
        Self {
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
        }
    }
}

#[model]
pub struct Template {
    pub id: i64,
    pub category_id: i64,
    pub name: String,
    pub slug: String,
    pub template_key: String,
    pub thumbnail_path: Option<String>,
    pub blade_path: String,
    #[default]
    pub is_premium: bool,
    #[default]
    pub is_active: bool,
    pub theme_config: ThemeConfig,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub category: BelongsTo<Category>,
    #[has_many]
    pub invitations: HasMany<Invitation>,
}

#[factory(Template)]
pub struct TemplateFactory;

impl TemplateFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<Template> {
        let name = fake.words(2);
        let slug = format!("{}-{}", name.to_lowercase().replace(' ', "-"), fake.number(100..999));
        let template_key = slug.clone();
        let theme = ThemeConfig::default();

        create!(Template {
            category: Category::factory(),
            name,
            slug,
            template_key,
            blade_path: "invitation-templates.classic-floral",
            is_premium: false,
            is_active: true,
            theme_config: theme,
        })
    }
}
