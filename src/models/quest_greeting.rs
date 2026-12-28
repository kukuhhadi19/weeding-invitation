use laravel::model::{BelongsTo, model};
use laravel::time::Timestamp;

use crate::models::Invitation;

#[model]
pub struct QuestGreeting {
    pub id: i64,
    pub invitation_id: i64,
    pub guest_name: String,
    pub emote: Option<String>,
    pub message: Option<String>,
    pub ip_address: Option<String>,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub invitation: BelongsTo<Invitation>,
}
