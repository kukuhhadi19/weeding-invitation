use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("quest_greetings", |table| {
            table.id();
            table.foreign_id("invitation_id").constrained().cascade_on_delete();
            table.string("guest_name");
            table.string("emote").nullable();
            table.string("message").nullable();
            table.string("ip_address").nullable();
            table.timestamps();
            table.index(["invitation_id", "id"]);
        })
        .await
}
