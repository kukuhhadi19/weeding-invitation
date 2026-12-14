use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("invitations", |table| {
            table.id();
            table.foreign_id("user_id").constrained().cascade_on_delete();
            table
                .foreign_id("template_id")
                .constrained()
                .restrict_on_delete();
            table.string("slug").unique();
            table.string("status").default("draft").index();
            table.string("groom_name");
            table.string("groom_nickname").nullable();
            table.string("groom_parents").nullable();
            table.string("bride_name");
            table.string("bride_nickname").nullable();
            table.string("bride_parents").nullable();
            table.text("couple_story_intro").nullable();
            table.jsonb("gift_info").nullable();
            table.boolean("music_enabled").default(false);
            table.string("music_url").nullable();
            table.boolean("wishes_auto_approve").default(true);
            table.timestamp("last_autosaved_at").nullable();
            table.timestamp("published_at").nullable();
            table.timestamps();
        })
        .await
}
