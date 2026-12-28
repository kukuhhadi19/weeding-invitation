use laravel::db::Transaction;

pub async fn migrate(tx: &mut Transaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .alter("wishes", |table| {
            table.string("sticker_key").nullable();
            table.string("voice_note_path").nullable();
            table.integer("voice_note_duration_sec").nullable();
        })
        .await
}
