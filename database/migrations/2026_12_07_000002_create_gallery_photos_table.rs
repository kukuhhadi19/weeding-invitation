use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("gallery_photos", |table| {
            table.id();
            table
                .foreign_id("invitation_id")
                .constrained()
                .cascade_on_delete();
            table.string("photo_path");
            table.string("caption").nullable();
            table.integer("sort_order").default(0).index();
            table.timestamps();
        })
        .await
}
