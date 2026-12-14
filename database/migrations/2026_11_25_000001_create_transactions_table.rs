use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("transactions", |table| {
            table.id();
            table.foreign_id("user_id").constrained().cascade_on_delete();
            table
                .foreign_id("subscription_tier_id")
                .constrained()
                .restrict_on_delete();
            table.string("midtrans_order_id").unique();
            table.string("midtrans_transaction_id").nullable().index();
            table.integer("amount");
            table.string("status").default("pending").index();
            table.string("payment_type").nullable();
            table.string("snap_token").nullable();
            table.jsonb("midtrans_payload").nullable();
            table.timestamp("paid_at").nullable();
            table.timestamps();
        })
        .await
}
