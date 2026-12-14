use laravel::model::{Faker, HasMany, IntoCreate, create, factory, model};
use laravel::time::Timestamp;

use crate::models::Template;

#[model]
pub struct Category {
    pub id: i64,
    pub name: String,
    pub slug: String,
    pub description: Option<String>,
    pub icon: Option<String>,
    #[default]
    pub sort_order: i32,
    #[default]
    pub is_active: bool,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[has_many]
    pub templates: HasMany<Template>,
}

#[factory(Category)]
pub struct CategoryFactory;

impl CategoryFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<Category> {
        let name = fake.words(2);
        let slug = format!("{}-{}", name.to_lowercase().replace(' ', "-"), fake.number(100..999));

        create!(Category {
            name,
            slug,
            sort_order: 1,
            is_active: true,
        })
    }
}
