use laravel::prelude::*;
use serde_json::{Value, json};

use crate::config::midtrans::MidtransConfig;
use crate::services::midtrans::{self, MidtransWebhookPayload};

pub async fn webhook(Json(raw_payload): Json<Value>) -> laravel::Result<Json<Value>> {
    let midtrans_cfg = laravel::config().section::<MidtransConfig>().clone();
    let payload: MidtransWebhookPayload = serde_json::from_value(raw_payload.clone())
        .map_err(|_| laravel::abort_with(422, "Payload notifikasi Midtrans tidak valid."))?;

    let transaction = midtrans::handle_webhook(&midtrans_cfg, payload, raw_payload).await?;

    Ok(Json(json!({
        "status": "ok",
        "order_id": transaction.midtrans_order_id,
        "transaction_status": transaction.status,
    })))
}
