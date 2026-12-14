use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("subscription_tiers", |table| {
            table.id();
            table.string("name");
            table.string("slug").unique();
            table.integer("price_monthly").default(0);
            table.integer("max_active_invitations").default(1);
            table.integer("max_gallery_photos").default(5);
            table.boolean("remove_watermark").default(false);
            table.boolean("custom_slug").default(false);
            table.boolean("priority_support").default(false);
            table.string("analytics_level").default("none");
            table.jsonb("features_json").nullable();
            table.timestamps();
        })
        .await
}
