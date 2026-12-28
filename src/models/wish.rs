use laravel::model::{BelongsTo, Faker, IntoCreate, create, factory, model};
use laravel::time::Timestamp;

use crate::models::Invitation;

#[model]
pub struct Wish {
    pub id: i64,
    pub invitation_id: i64,
    pub guest_name: String,
    pub message: String,
    #[default]
    pub attendance: String,
    pub ip_address: Option<String>,
    pub sticker_key: Option<String>,
    pub voice_note_path: Option<String>,
    pub voice_note_duration_sec: Option<i32>,
    #[default]
    pub is_visible: bool,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub invitation: BelongsTo<Invitation>,
}

impl Wish {
    pub const ATTENDANCE_HADIR: &str = "hadir";
    pub const ATTENDANCE_TIDAK_HADIR: &str = "tidak_hadir";
    pub const ATTENDANCE_BELUM_PASTI: &str = "belum_pasti";

    pub fn attendance_label_for(value: &str) -> &'static str {
        match value {
            Self::ATTENDANCE_HADIR => "Hadir",
            Self::ATTENDANCE_TIDAK_HADIR => "Tidak Hadir",
            _ => "Belum Pasti",
        }
    }

    pub fn attendance_label(&self) -> &'static str {
        Self::attendance_label_for(&self.attendance)
    }
}

#[factory(Wish)]
pub struct WishFactory;

impl WishFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<Wish> {
        create!(Wish {
            invitation: Invitation::factory(),
            guest_name: fake.name(),
            message: fake.sentence(),
            attendance: Wish::ATTENDANCE_HADIR,
            ip_address: Some("127.0.0.1".to_owned()),
            is_visible: true,
        })
    }
}
