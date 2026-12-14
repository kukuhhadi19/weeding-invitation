use laravel::model::{BelongsTo, Faker, IntoCreate, create, factory, model};
use laravel::time::{Timestamp, civil};

use crate::models::Invitation;

#[model]
pub struct LoveStory {
    pub id: i64,
    pub invitation_id: i64,
    pub title: String,
    pub story_date: civil::Date,
    pub description: String,
    pub photo_path: Option<String>,
    #[default]
    pub sort_order: i32,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub invitation: BelongsTo<Invitation>,
}

#[factory(LoveStory)]
pub struct LoveStoryFactory;

impl LoveStoryFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<LoveStory> {
        create!(LoveStory {
            invitation: Invitation::factory(),
            title: fake.sentence(),
            story_date: civil::date(2024, 5, 14),
            description: fake.paragraph(),
            sort_order: 0,
        })
    }
}
