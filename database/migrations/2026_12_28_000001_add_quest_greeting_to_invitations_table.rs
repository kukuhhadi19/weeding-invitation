use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .alter("invitations", |table| {
            table.string("quest_greeting_audio_path").nullable();
            table.jsonb("quest_greeting_script").nullable();
        })
        .await
}
