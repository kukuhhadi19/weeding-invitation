use laravel::model::{BelongsTo, Faker, IntoCreate, create, factory, model};
use laravel::time::{Timestamp, civil};

use crate::models::Invitation;

#[model]
pub struct Event {
    pub id: i64,
    pub invitation_id: i64,
    #[column("type")]
    pub event_type: String,
    pub title: String,
    pub event_date: Option<civil::Date>,
    pub start_time: Option<civil::Time>,
    pub end_time: Option<civil::Time>,
    pub venue_name: Option<String>,
    pub venue_address: Option<String>,
    pub maps_embed_url: Option<String>,
    #[default]
    pub is_active: bool,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub invitation: BelongsTo<Invitation>,
}

impl Event {
    pub const TYPE_AKAD: &str = "akad";
    pub const TYPE_RESEPSI: &str = "resepsi";
}

#[factory(Event)]
pub struct EventFactory;

impl EventFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<Event> {
        let _ = fake;
        create!(Event {
            invitation: Invitation::factory(),
            event_type: Event::TYPE_AKAD,
            title: "Akad Nikah",
            event_date: civil::date(2027, 6, 20),
            start_time: civil::time(8, 0, 0, 0),
            end_time: civil::time(10, 0, 0, 0),
            venue_name: "Masjid Agung",
            venue_address: "Jl. Sisingamangaraja No. 1, Jakarta Selatan",
            is_active: true,
        })
    }
}
