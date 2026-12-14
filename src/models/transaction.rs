use laravel::model::{BelongsTo, Faker, IntoCreate, create, factory, model};
use laravel::time::Timestamp;

use crate::models::{SubscriptionTier, User};

#[model]
pub struct Transaction {
    pub id: i64,
    pub user_id: i64,
    pub subscription_tier_id: i64,
    pub midtrans_order_id: String,
    pub midtrans_transaction_id: Option<String>,
    pub amount: i32,
    #[default]
    pub status: String,
    pub payment_type: Option<String>,
    pub snap_token: Option<String>,
    pub midtrans_payload: Option<serde_json::Value>,
    pub paid_at: Option<Timestamp>,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,

    #[belongs_to]
    pub user: BelongsTo<User>,
    #[belongs_to]
    pub subscription_tier: BelongsTo<SubscriptionTier>,
}

impl Transaction {
    pub const STATUS_PENDING: &str = "pending";
    pub const STATUS_SUCCESS: &str = "success";
    pub const STATUS_FAILED: &str = "failed";
    pub const STATUS_EXPIRED: &str = "expired";
}

#[factory(Transaction)]
pub struct TransactionFactory;

impl TransactionFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<Transaction> {
        let order_id = format!("INV-{}", fake.number(100_000..999_999));

        create!(Transaction {
            user: User::factory(),
            subscription_tier: SubscriptionTier::factory(),
            midtrans_order_id: order_id,
            amount: 99_000,
            status: Transaction::STATUS_PENDING,
        })
    }
}
