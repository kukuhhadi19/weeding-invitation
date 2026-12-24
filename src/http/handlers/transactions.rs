use laravel::prelude::*;
use laravel::view::View;
use serde::Serialize;

use crate::config::midtrans::MidtransConfig;
use crate::models::{SubscriptionTier, Transaction, User};
use crate::services::{invitation as invitation_service, midtrans, subscription};

#[derive(Serialize)]
struct TransactionRowView {
    id: i64,
    order_id: String,
    midtrans_transaction_id: Option<String>,
    tier_name: String,
    formatted_amount: String,
    status: String,
    payment_type: Option<String>,
    paid_at_label: Option<String>,
    created_at_label: String,
}

#[laravel::query]
pub struct TransactionFilterQuery {
    #[default = "all".to_owned()]
    status: String,
    #[default]
    q: String,
}

pub async fn index(user: Authenticated<User>, Query(filters): Query<TransactionFilterQuery>) -> laravel::Result<View> {
    let status_filter = filters.status.trim().to_ascii_lowercase();
    let search_term = filters.q.trim().to_ascii_lowercase();

    let all_user_tx = Transaction::query()
        .filter(Transaction::user_id.eq(user.id))
        .order_by(Transaction::created_at.desc())
        .get()
        .await?;

    let tiers = SubscriptionTier::all().await?;

    let total_count = all_user_tx.len();
    let success_count = all_user_tx
        .iter()
        .filter(|t| t.status == Transaction::STATUS_SUCCESS)
        .count();
    let pending_count = all_user_tx
        .iter()
        .filter(|t| t.status == Transaction::STATUS_PENDING)
        .count();

    let rows: Vec<TransactionRowView> = all_user_tx
        .into_iter()
        .filter(|tx| status_filter == "all" || status_filter.is_empty() || tx.status == status_filter)
        .filter(|tx| {
            if search_term.is_empty() {
                return true;
            }
            tx.midtrans_order_id.to_ascii_lowercase().contains(&search_term)
                || tx
                    .midtrans_transaction_id
                    .as_deref()
                    .unwrap_or_default()
                    .to_ascii_lowercase()
                    .contains(&search_term)
                || tx
                    .payment_type
                    .as_deref()
                    .unwrap_or_default()
                    .to_ascii_lowercase()
                    .contains(&search_term)
        })
        .map(|tx| {
            let tier_name = tiers
                .iter()
                .find(|tier| tier.id == tx.subscription_tier_id)
                .map_or_else(|| "Paket".to_owned(), |tier| tier.name.clone());

            TransactionRowView {
                id: tx.id,
                order_id: tx.midtrans_order_id,
                midtrans_transaction_id: tx.midtrans_transaction_id,
                tier_name,
                formatted_amount: subscription::format_idr(i64::from(tx.amount)),
                status: tx.status,
                payment_type: tx.payment_type,
                paid_at_label: tx.paid_at.map(invitation_service::format_timestamp_for_ui),
                created_at_label: invitation_service::format_timestamp_for_ui(tx.created_at),
            }
        })
        .collect();

    Ok(view(
        "transactions",
        data! {
            transactions => rows,
            status_filter,
            search_query => filters.q,
            total_count,
            success_count,
            pending_count,
        },
    ))
}

pub async fn sync(user: Authenticated<User>, Params(id): Params<i64>) -> laravel::Result<Redirect> {
    let tx = Transaction::find_or_fail(id).await?;
    if tx.user_id != user.id {
        laravel::abort!(404);
    }

    let midtrans_cfg = laravel::config().section::<MidtransConfig>().clone();
    if !midtrans_cfg.is_configured() {
        return Ok(Redirect::to("/transactions").with("error", "Kredensial Midtrans belum dikonfigurasi pada server."));
    }

    match midtrans::sync_transaction_status(&midtrans_cfg, &tx).await {
        Ok(outcome) => {
            if !outcome.found_in_midtrans {
                Ok(Redirect::to("/transactions").with(
                    "warning",
                    format!(
                        "Transaksi {} belum tercatat di Midtrans (pembayaran belum diselesaikan).",
                        tx.midtrans_order_id
                    ),
                ))
            } else if outcome.transaction.status == Transaction::STATUS_SUCCESS {
                let msg = if outcome.status_changed {
                    format!(
                        "Pembayaran {} berhasil diverifikasi! Paket langganan Anda telah aktif.",
                        tx.midtrans_order_id
                    )
                } else {
                    format!("Transaksi {} sudah berstatus berhasil.", tx.midtrans_order_id)
                };
                Ok(Redirect::to("/transactions").with("status", msg))
            } else if outcome.transaction.status == Transaction::STATUS_PENDING {
                Ok(Redirect::to("/transactions").with(
                    "warning",
                    format!(
                        "Transaksi {} masih menunggu penyelesaian pembayaran di Midtrans.",
                        tx.midtrans_order_id
                    ),
                ))
            } else {
                Ok(Redirect::to("/transactions").with(
                    "status",
                    format!(
                        "Status transaksi {} diperbarui menjadi {}.",
                        tx.midtrans_order_id,
                        outcome.transaction.status.to_uppercase()
                    ),
                ))
            }
        }
        Err(error) => Ok(Redirect::to("/transactions").with("error", error.to_string())),
    }
}
