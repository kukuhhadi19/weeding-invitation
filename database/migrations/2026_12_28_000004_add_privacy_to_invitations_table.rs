use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .alter("invitations", |table| {
            table.boolean("is_private").default(false);
            table.text("access_code_hash").nullable();
            table.text("private_message").nullable();
        })
        .await
}
