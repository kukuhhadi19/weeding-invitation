use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("events", |table| {
            table.id();
            table
                .foreign_id("invitation_id")
                .constrained()
                .cascade_on_delete();
            table.string("type");
            table.string("title");
            table.date("event_date").nullable();
            table.time("start_time").nullable();
            table.time("end_time").nullable();
            table.string("venue_name").nullable();
            table.text("venue_address").nullable();
            table.text("maps_embed_url").nullable();
            table.boolean("is_active").default(true).index();
            table.timestamps();

            table.unique(["invitation_id", "type"]);
        })
        .await
}
