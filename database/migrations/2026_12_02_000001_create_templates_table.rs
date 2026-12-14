use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("templates", |table| {
            table.id();
            table
                .foreign_id("category_id")
                .constrained()
                .restrict_on_delete();
            table.string("name");
            table.string("slug").unique();
            table.string("template_key").unique();
            table.string("thumbnail_path").nullable();
            table.string("blade_path");
            table.boolean("is_premium").default(false).index();
            table.boolean("is_active").default(true).index();
            table.jsonb("theme_config");
            table.timestamps();
        })
        .await
}
