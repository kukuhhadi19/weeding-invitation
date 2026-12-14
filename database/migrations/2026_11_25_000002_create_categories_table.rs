use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("categories", |table| {
            table.id();
            table.string("name");
            table.string("slug").unique();
            table.text("description").nullable();
            table.string("icon").nullable();
            table.integer("sort_order").default(0).index();
            table.boolean("is_active").default(true).index();
            table.timestamps();
        })
        .await
}
