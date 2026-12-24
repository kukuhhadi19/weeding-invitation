use laravel::db;
use laravel::http::client;
use laravel::model::{create, update};
use laravel::prelude::*;
use serde::{Deserialize, Serialize};
use serde_json::{Value, json};
use sha2::{Digest, Sha512};
use subtle::ConstantTimeEq;

use crate::config::midtrans::MidtransConfig;
use crate::models::{SubscriptionTier, Transaction, User};

#[derive(Debug, Clone, Deserialize, Serialize)]
pub struct MidtransWebhookPayload {
    pub order_id: Option<String>,
    pub status_code: Option<String>,
    pub gross_amount: Option<String>,
    pub signature_key: Option<String>,
    pub transaction_status: Option<String>,
    pub fraud_status: Option<String>,
    pub payment_type: Option<String>,
    pub transaction_id: Option<String>,
}

pub fn is_valid_signature(
    server_key: &str,
    order_id: &str,
    status_code: &str,
    gross_amount: &str,
    signature_key: &str,
) -> bool {
    if server_key.is_empty()
        || order_id.is_empty()
        || status_code.is_empty()
        || gross_amount.is_empty()
        || signature_key.is_empty()
    {
        return false;
    }

    let raw = format!("{order_id}{status_code}{gross_amount}{server_key}");
    let expected = hex::encode(Sha512::digest(raw.as_bytes()));

    expected
        .as_bytes()
        .ct_eq(signature_key.trim().to_ascii_lowercase().as_bytes())
        .into()
}

pub fn map_transaction_status(transaction_status: &str, fraud_status: Option<&str>) -> &'static str {
    let status = transaction_status.trim().to_ascii_lowercase();
    let fraud = fraud_status.map(|f| f.trim().to_ascii_lowercase());

    match status.as_str() {
        "settlement" => Transaction::STATUS_SUCCESS,
        "capture" => match fraud.as_deref() {
            Some("challenge") => Transaction::STATUS_PENDING,
            Some("deny") => Transaction::STATUS_FAILED,
            _ => Transaction::STATUS_SUCCESS,
        },
        "pending" => Transaction::STATUS_PENDING,
        "expire" => Transaction::STATUS_EXPIRED,
        "deny" | "cancel" | "failure" => Transaction::STATUS_FAILED,
        _ => Transaction::STATUS_PENDING,
    }
}

pub async fn initiate_checkout(
    config: &MidtransConfig,
    user: &User,
    tier: &SubscriptionTier,
    finish_base_url: &str,
) -> laravel::Result<Transaction> {
    if tier.price_monthly <= 0 {
        laravel::abort!(422, "Paket Free tidak memerlukan pembayaran.");
    }

    if !config.is_configured() {
        laravel::abort!(503, "Kredensial Midtrans Sandbox belum diatur pada server.");
    }

    let order_id = format!(
        "INV-{}-{}-{}",
        user.id,
        laravel::now().timestamp().as_second(),
        laravel::str::random(6).to_ascii_uppercase()
    );

    let mut transaction = create!(Transaction {
        user_id: user.id,
        subscription_tier_id: tier.id,
        midtrans_order_id: &order_id,
        amount: tier.price_monthly,
        status: Transaction::STATUS_PENDING,
    })
    .await?;

    let finish_url = if finish_base_url.contains('?') {
        format!("{finish_base_url}&order={order_id}")
    } else {
        format!("{finish_base_url}?order={order_id}")
    };

    let snap_result = create_snap_token(config, &transaction, user, tier, &finish_url).await;

    match snap_result {
        Ok(token) => {
            update!(transaction { snap_token: token }).await?;
            Ok(transaction)
        }
        Err(error) => {
            update!(transaction {
                status: Transaction::STATUS_FAILED
            })
            .await?;
            Err(error)
        }
    }
}

pub async fn create_snap_token(
    config: &MidtransConfig,
    transaction: &Transaction,
    user: &User,
    tier: &SubscriptionTier,
    finish_url: &str,
) -> laravel::Result<String> {
    let server_key = config.server_key.as_deref().unwrap_or_default().trim();
    if server_key.is_empty() {
        return Err(laravel::Error::msg(
            "Kredensial Midtrans belum dikonfigurasi pada server.",
        ));
    }

    let item_name: String = format!("Paket {} (1 Bulan)", tier.name).chars().take(50).collect();
    let customer_name: String = user.name.trim().chars().take(50).collect();

    let payload = json!({
        "transaction_details": {
            "order_id": transaction.midtrans_order_id,
            "gross_amount": transaction.amount,
        },
        "item_details": [{
            "id": tier.slug,
            "price": transaction.amount,
            "quantity": 1,
            "name": item_name,
        }],
        "customer_details": {
            "first_name": customer_name,
            "email": user.email,
        },
        "credit_card": {
            "secure": config.is_3ds,
        },
        "callbacks": {
            "finish": finish_url,
        },
    });

    let response = client::post(config.snap_api_url())
        .basic_auth(server_key, "")
        .accept_json()
        .json(payload)
        .await?;

    if response.failed() {
        tracing::error!(
            order_id = %transaction.midtrans_order_id,
            status = %response.status(),
            body = %response.text(),
            "Midtrans Snap token generation failed"
        );
        return Err(laravel::Error::msg(
            "Gagal membuat sesi pembayaran Midtrans. Silakan coba beberapa saat lagi.",
        ));
    }

    let body: Value = response.json()?;
    let Some(token) = body.get("token").and_then(Value::as_str).filter(|t| !t.is_empty()) else {
        return Err(laravel::Error::msg(
            "Respon Midtrans tidak menyertakan Snap token yang valid.",
        ));
    };

    Ok(token.to_owned())
}

#[derive(Debug, Clone)]
pub struct StatusSyncOutcome {
    pub transaction: Transaction,
    pub found_in_midtrans: bool,
    pub status_changed: bool,
}

pub async fn apply_status_update(
    order_id: &str,
    gross_amount: Option<&str>,
    transaction_status: &str,
    fraud_status: Option<&str>,
    transaction_id: Option<String>,
    payment_type: Option<String>,
    raw_payload: Value,
) -> laravel::Result<Transaction> {
    let mapped_status = map_transaction_status(transaction_status, fraud_status);

    let parsed_gross = gross_amount.map(|amount| {
        amount
            .trim()
            .split('.')
            .next()
            .and_then(|whole| whole.parse::<i32>().ok())
            .unwrap_or(-1)
    });

    db::transaction(async |_| {
        let mut transaction = Transaction::first_where(Transaction::midtrans_order_id.eq(order_id))
            .await?
            .or_abort(404)?;

        if let Some(gross) = parsed_gross
            && gross != transaction.amount
        {
            laravel::abort!(422, "Nominal pembayaran tidak sesuai dengan transaksi.");
        }

        let was_success = transaction.status == Transaction::STATUS_SUCCESS;
        let next_status = if was_success {
            Transaction::STATUS_SUCCESS.to_owned()
        } else {
            mapped_status.to_owned()
        };

        let next_paid_at = if next_status == Transaction::STATUS_SUCCESS {
            Some(transaction.paid_at.unwrap_or_else(|| laravel::now().timestamp()))
        } else {
            transaction.paid_at
        };

        let next_tx_id = transaction_id.or_else(|| transaction.midtrans_transaction_id.clone());
        let next_payment_type = payment_type.or_else(|| transaction.payment_type.clone());

        update!(transaction {
            status: next_status,
            midtrans_transaction_id: next_tx_id,
            payment_type: next_payment_type,
            midtrans_payload: raw_payload.clone(),
            paid_at: next_paid_at,
        })
        .await?;

        if !was_success
            && mapped_status == Transaction::STATUS_SUCCESS
            && let Some(mut owner) = User::find(transaction.user_id).await?
        {
            let is_extending_same_tier = owner.subscription_tier_id == Some(transaction.subscription_tier_id)
                && owner.subscription_expires_at.is_some_and(|expires| expires.is_future());

            let next_expiry = if is_extending_same_tier {
                let current_exp = owner.subscription_expires_at.expect("checked above");
                current_exp.in_tz("UTC")?.plus(1.month()).timestamp()
            } else {
                laravel::now().plus(1.month()).timestamp()
            };

            update!(owner {
                subscription_tier_id: transaction.subscription_tier_id,
                subscription_expires_at: next_expiry,
            })
            .await?;
        }

        Ok(transaction)
    })
    .await
}

pub async fn handle_webhook(
    config: &MidtransConfig,
    payload: MidtransWebhookPayload,
    raw_payload: Value,
) -> laravel::Result<Transaction> {
    let order_id = payload.order_id.as_deref().unwrap_or_default().trim();
    let status_code = payload.status_code.as_deref().unwrap_or_default().trim();
    let gross_amount = payload.gross_amount.as_deref().unwrap_or_default().trim();
    let signature_key = payload.signature_key.as_deref().unwrap_or_default().trim();
    let secret_key = config.webhook_secret_key();

    if !is_valid_signature(secret_key, order_id, status_code, gross_amount, signature_key) {
        laravel::abort!(403, "Signature Midtrans tidak valid.");
    }

    apply_status_update(
        order_id,
        Some(gross_amount),
        payload.transaction_status.as_deref().unwrap_or_default(),
        payload.fraud_status.as_deref(),
        payload.transaction_id,
        payload.payment_type,
        raw_payload,
    )
    .await
}

pub async fn sync_transaction_status(
    config: &MidtransConfig,
    transaction: &Transaction,
) -> laravel::Result<StatusSyncOutcome> {
    if transaction.status == Transaction::STATUS_SUCCESS {
        return Ok(StatusSyncOutcome {
            transaction: transaction.clone(),
            found_in_midtrans: true,
            status_changed: false,
        });
    }

    let server_key = config.server_key.as_deref().unwrap_or_default().trim();
    if server_key.is_empty() {
        return Err(laravel::Error::msg(
            "Kredensial Midtrans belum dikonfigurasi pada server.",
        ));
    }

    let response = client::get(config.status_api_url(&transaction.midtrans_order_id))
        .basic_auth(server_key, "")
        .accept_json()
        .await?;

    if response.status().as_u16() == 404 {
        return Ok(StatusSyncOutcome {
            transaction: transaction.clone(),
            found_in_midtrans: false,
            status_changed: false,
        });
    }

    if response.failed() {
        tracing::error!(
            order_id = %transaction.midtrans_order_id,
            status = %response.status(),
            body = %response.text(),
            "Midtrans transaction status check failed"
        );
        return Err(laravel::Error::msg(
            "Gagal menghubungi API status Midtrans. Silakan coba beberapa saat lagi.",
        ));
    }

    let body: Value = response.json()?;
    let api_status_code = body.get("status_code").and_then(Value::as_str).unwrap_or_default();
    let tx_status = body
        .get("transaction_status")
        .and_then(Value::as_str)
        .map(str::trim)
        .unwrap_or_default()
        .to_owned();

    // Midtrans Status API returns HTTP 200 with JSON status_code "404" when checkout was abandoned.
    if api_status_code == "404" || tx_status.is_empty() {
        return Ok(StatusSyncOutcome {
            transaction: transaction.clone(),
            found_in_midtrans: false,
            status_changed: false,
        });
    }

    let gross_amount = body.get("gross_amount").and_then(Value::as_str).map(ToOwned::to_owned);
    let fraud_status = body.get("fraud_status").and_then(Value::as_str).map(ToOwned::to_owned);
    let tx_id = body
        .get("transaction_id")
        .and_then(Value::as_str)
        .map(ToOwned::to_owned);
    let payment_type = body.get("payment_type").and_then(Value::as_str).map(ToOwned::to_owned);

    let prev_status = transaction.status.clone();
    let updated = apply_status_update(
        &transaction.midtrans_order_id,
        gross_amount.as_deref(),
        &tx_status,
        fraud_status.as_deref(),
        tx_id,
        payment_type,
        body,
    )
    .await?;

    let status_changed = updated.status != prev_status;
    Ok(StatusSyncOutcome {
        transaction: updated,
        found_in_midtrans: true,
        status_changed,
    })
}

pub async fn sync_order_by_id_for_user(
    config: &MidtransConfig,
    user_id: i64,
    order_id: &str,
) -> Option<StatusSyncOutcome> {
    let trimmed = order_id.trim();
    if trimmed.is_empty() || !config.is_configured() {
        return None;
    }

    let tx = Transaction::first_where(Transaction::midtrans_order_id.eq(trimmed) & Transaction::user_id.eq(user_id))
        .await
        .ok()??;

    if tx.status != Transaction::STATUS_PENDING {
        return None;
    }

    match sync_transaction_status(config, &tx).await {
        Ok(outcome) => Some(outcome),
        Err(error) => {
            tracing::warn!(order_id = trimmed, error = %error, "Auto-sync Midtrans status skipped");
            None
        }
    }
}
