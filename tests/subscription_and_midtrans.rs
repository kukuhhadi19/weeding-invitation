use app::models::{Invitation, SubscriptionTier, Transaction, User};
use app::services::{midtrans, subscription};
use laravel::http::client;
use laravel::model::create;
use laravel::prelude::*;
use laravel::testing::prelude::*;
use sha2::{Digest, Sha512};

fn sign_webhook(order_id: &str, status_code: &str, gross_amount: &str, server_key: &str) -> String {
    let raw = format!("{order_id}{status_code}{gross_amount}{server_key}");
    hex::encode(Sha512::digest(raw.as_bytes()))
}

#[laravel::test]
async fn subscription_tiers_and_limits_evaluate_correctly(app: Application) -> laravel::Result<()> {
    app.seed(app::seeders::subscription_tiers).await;

    assert_eq!(subscription::format_idr(0), "Gratis");
    assert_eq!(subscription::format_idr(99_000), "Rp 99.000");
    assert_eq!(subscription::format_idr(199_000), "Rp 199.000");

    let free_tier = SubscriptionTier::first_where(SubscriptionTier::slug.eq("free"))
        .await?
        .expect("free tier seeded");
    let premium_tier = SubscriptionTier::first_where(SubscriptionTier::slug.eq("premium"))
        .await?
        .expect("premium tier seeded");

    let free_user = create!(User {
        name: "Free User",
        email: "free@example.com",
        password: "Password123",
        email_verified_at: laravel::now(),
        subscription_tier_id: Some(free_tier.id),
    })
    .await?;

    assert!(subscription::can_create_invitation(&free_user, None).await?);
    assert!(!subscription::can_use_template(&free_user, true).await?);
    assert!(!subscription::can_use_custom_slug(&free_user).await?);

    // Expired paid subscription falls back cleanly to Free tier.
    let expired_user = create!(User {
        name: "Expired User",
        email: "expired@example.com",
        password: "Password123",
        email_verified_at: laravel::now(),
        subscription_tier_id: Some(premium_tier.id),
        subscription_expires_at: Some(laravel::now().minus(2.days()).timestamp()),
    })
    .await?;

    let resolved = subscription::resolve_tier(&expired_user).await?;
    assert_eq!(resolved.slug, "free");

    let template = app::models::Template::factory().create().await?;
    create!(Invitation {
        user_id: free_user.id,
        template_id: template.id,
        slug: "free-first-invite",
        status: Invitation::STATUS_DRAFT,
        groom_name: "Raka",
        bride_name: "Dina",
    })
    .await?;

    assert!(subscription::has_reached_invitation_limit(&free_user).await?);
    app.get("/invitations/create")
        .acting_as(&free_user)
        .await
        .assert_redirect_to("/subscription");

    Ok(())
}

#[laravel::test]
async fn midtrans_checkout_and_webhook_upgrade_user_tier_idempotently(app: Application) -> laravel::Result<()> {
    app.seed(app::seeders::subscription_tiers).await;

    let user = User::factory().create().await?;
    let premium = SubscriptionTier::first_where(SubscriptionTier::slug.eq("premium"))
        .await?
        .expect("premium seeded");

    let http = client::fake().with("app.sandbox.midtrans.com/*", json!({ "token": "snap-token-xyz" }));

    let checkout_resp = app
        .post("/subscription/checkout")
        .acting_as(&user)
        .header("accept", "application/json")
        .json(json!({ "tier_id": premium.id }))
        .await;

    checkout_resp
        .assert_ok()
        .assert_json_matches(|j| j.equals("snap_token", "snap-token-xyz").etc());

    http.assert_sent_count(1);

    let tx = Transaction::query()
        .filter(Transaction::user_id.eq(user.id))
        .first()
        .await?
        .expect("pending transaction stored");
    assert_eq!(tx.status, Transaction::STATUS_PENDING);
    assert_eq!(tx.amount, premium.price_monthly);

    let gross = format!("{}.00", premium.price_monthly);

    // Invalid signature must fail with 403
    app.post("/api/midtrans/notification")
        .json(json!({
            "order_id": tx.midtrans_order_id,
            "status_code": "200",
            "gross_amount": gross,
            "signature_key": "bad-sig",
            "transaction_status": "settlement"
        }))
        .await
        .assert_forbidden();

    let valid_sig = sign_webhook(&tx.midtrans_order_id, "200", &gross, "SB-Mid-server-secret");

    app.post("/api/midtrans/notification")
        .json(json!({
            "order_id": tx.midtrans_order_id,
            "status_code": "200",
            "gross_amount": gross,
            "signature_key": valid_sig,
            "transaction_status": "settlement",
            "payment_type": "qris",
            "transaction_id": "mid-tx-001"
        }))
        .await
        .assert_ok()
        .assert_json_matches(|j| j.equals("transaction_status", "success").etc());

    let updated_user = User::find_or_fail(user.id).await?;
    assert_eq!(updated_user.subscription_tier_id, Some(premium.id));
    let first_expiry = updated_user.subscription_expires_at.expect("expiry timestamp set");

    // Duplicate settlement webhook must be idempotent (expiry must not extend twice).
    app.post("/api/midtrans/notification")
        .json(json!({
            "order_id": tx.midtrans_order_id,
            "status_code": "200",
            "gross_amount": gross,
            "signature_key": valid_sig,
            "transaction_status": "settlement"
        }))
        .await
        .assert_ok();

    let after_dupe = User::find_or_fail(user.id).await?;
    assert_eq!(after_dupe.subscription_expires_at, Some(first_expiry));

    app.get("/subscription")
        .acting_as(&after_dupe)
        .await
        .assert_ok()
        .assert_view_is("subscription");

    app.get("/transactions")
        .acting_as(&after_dupe)
        .await
        .assert_ok()
        .assert_see(&tx.midtrans_order_id);

    assert_eq!(midtrans::map_transaction_status("expire", None), "expired");

    Ok(())
}

#[laravel::test]
async fn midtrans_signature_key_and_status_sync_work(app: Application) -> laravel::Result<()> {
    app.seed(app::seeders::subscription_tiers).await;

    // 1. webhook_secret_key prefers MIDTRANS_SIGNATURE_KEY and falls back to MIDTRANS_SERVER_KEY
    let cfg_fallback = app::config::midtrans::MidtransConfig {
        merchant_id: Some("M123".to_owned()),
        client_key: Some("SB-Mid-client-x".to_owned()),
        server_key: Some("SB-Mid-server-fallback".to_owned()),
        signature_key: Some("   ".to_owned()),
        is_production: false,
        is_3ds: true,
    };
    assert_eq!(cfg_fallback.webhook_secret_key(), "SB-Mid-server-fallback");

    let cfg_dedicated = app::config::midtrans::MidtransConfig {
        signature_key: Some("sig-secret-dedicated".to_owned()),
        ..cfg_fallback.clone()
    };
    assert_eq!(cfg_dedicated.webhook_secret_key(), "sig-secret-dedicated");

    let host = User::factory().create().await?;
    let other_user = User::factory().create().await?;
    let enterprise = SubscriptionTier::first_where(SubscriptionTier::slug.eq("enterprise"))
        .await?
        .expect("enterprise seeded");

    // 2. Manual sync handles Midtrans HTTP 200 / JSON status_code "404" (abandoned checkout)
    let abandoned = create!(Transaction {
        user_id: host.id,
        subscription_tier_id: enterprise.id,
        midtrans_order_id: "INV-ABANDONED-001",
        amount: enterprise.price_monthly,
        status: Transaction::STATUS_PENDING,
    })
    .await?;

    let settled_tx = create!(Transaction {
        user_id: host.id,
        subscription_tier_id: enterprise.id,
        midtrans_order_id: "INV-SETTLED-001",
        amount: enterprise.price_monthly,
        status: Transaction::STATUS_PENDING,
    })
    .await?;

    // Non-owner cannot sync another user's transaction
    app.post(format!("/transactions/{}/sync", settled_tx.id))
        .acting_as(&other_user)
        .await
        .assert_not_found();

    let _http = client::fake()
        .with(
            "api.sandbox.midtrans.com/v2/INV-ABANDONED-001/status",
            json!({
                "status_code": "404",
                "status_message": "Transaction doesn't exist."
            }),
        )
        .with(
            "api.sandbox.midtrans.com/v2/INV-SETTLED-001/status",
            json!({
                "status_code": "200",
                "order_id": "INV-SETTLED-001",
                "transaction_id": "mid-sync-001",
                "transaction_status": "settlement",
                "fraud_status": "accept",
                "payment_type": "bank_transfer",
                "gross_amount": format!("{}.00", enterprise.price_monthly),
            }),
        );

    app.post(format!("/transactions/{}/sync", abandoned.id))
        .acting_as(&host)
        .await
        .assert_redirect_to("/transactions");
    assert_eq!(
        Transaction::find_or_fail(abandoned.id).await?.status,
        Transaction::STATUS_PENDING
    );

    // 3. /transactions renders Cek Status button for pending rows
    app.get("/transactions")
        .acting_as(&host)
        .await
        .assert_ok()
        .assert_see("Cek Status");

    // 4. Returning to /subscription?order=INV-SETTLED-001 auto-syncs & upgrades tier immediately
    app.get("/subscription?order=INV-SETTLED-001")
        .acting_as(&host)
        .await
        .assert_ok()
        .assert_see("Enterprise");

    let refreshed_tx = Transaction::find_or_fail(settled_tx.id).await?;
    assert_eq!(refreshed_tx.status, Transaction::STATUS_SUCCESS);
    assert_eq!(refreshed_tx.payment_type.as_deref(), Some("bank_transfer"));

    let refreshed_user = User::find_or_fail(host.id).await?;
    assert_eq!(refreshed_user.subscription_tier_id, Some(enterprise.id));

    Ok(())
}
