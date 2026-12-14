use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("love_stories", |table| {
            table.id();
            table
                .foreign_id("invitation_id")
                .constrained()
                .cascade_on_delete();
            table.string("title");
            table.date("story_date");
            table.text("description");
            table.string("photo_path").nullable();
            table.integer("sort_order").default(0).index();
            table.timestamps();
        })
        .await
}
