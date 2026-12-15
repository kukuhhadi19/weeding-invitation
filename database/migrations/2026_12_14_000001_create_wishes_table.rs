use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("wishes", |table| {
            table.id();
            table.foreign_id("invitation_id").constrained().cascade_on_delete();
            table.string("guest_name");
            table.text("message");
            table.string("attendance").default("hadir");
            table.string("ip_address").nullable();
            table.boolean("is_visible").default(true);
            table.timestamps();
            table.index(["invitation_id", "is_visible", "id"]);
        })
        .await
}
