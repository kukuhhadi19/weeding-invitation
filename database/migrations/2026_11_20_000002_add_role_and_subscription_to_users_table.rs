use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .alter("users", |table| {
            table.string("role").default("user");
            table
                .foreign_id("subscription_tier_id")
                .nullable()
                .constrained()
                .null_on_delete();
            table.timestamp("subscription_expires_at").nullable();
        })
        .await
}
