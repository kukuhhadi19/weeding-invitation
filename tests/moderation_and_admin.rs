use app::http::handlers::auth;
use app::models::{Invitation, SubscriptionTier, Template, Transaction, User, Wish};
use laravel::model::create;
use laravel::prelude::*;
use laravel::testing::prelude::*;
use laravel::url;
use serde_json::json;

#[laravel::test]
async fn host_wish_moderation_toggle_mode_visibility_delete_and_policy_guard(app: Application) -> laravel::Result<()> {
    app.seed(app::seeders::categories).await;
    app.seed(app::seeders::templates).await;

    let tpl = Template::first_where(Template::is_active.eq(true))
        .await?
        .expect("seeded template");

    let host = create!(User {
        name: "Host Mempelai",
        email: "host-mod@example.com",
        password: "Password123",
        email_verified_at: laravel::now(),
        is_active: true,
    })
    .await?;

    let other_user = create!(User {
        name: "User Lain",
        email: "other-mod@example.com",
        password: "Password123",
        email_verified_at: laravel::now(),
        is_active: true,
    })
    .await?;

    let inv = create!(Invitation {
        user: &host,
        template: &tpl,
        slug: "moderasi-host",
        status: Invitation::STATUS_PUBLISHED,
        groom_name: "Arif",
        bride_name: "Nadia",
        music_enabled: false,
        wishes_auto_approve: true,
        published_at: Some(laravel::now()),
    })
    .await?;

    let other_inv = create!(Invitation {
        user: &other_user,
        template: &tpl,
        slug: "moderasi-other",
        status: Invitation::STATUS_PUBLISHED,
        groom_name: "Budi",
        bride_name: "Rani",
        music_enabled: false,
        wishes_auto_approve: true,
        published_at: Some(laravel::now()),
    })
    .await?;

    let visible_wish = create!(Wish {
        invitation_id: inv.id,
        guest_name: "Tamu Awal",
        message: "Selamat menempuh hidup baru!",
        attendance: Wish::ATTENDANCE_HADIR,
        ip_address: Some("10.10.0.1".to_owned()),
        is_visible: true,
    })
    .await?;

    let other_wish = create!(Wish {
        invitation_id: other_inv.id,
        guest_name: "Tamu Tetangga",
        message: "Doa dari sebelah",
        attendance: Wish::ATTENDANCE_HADIR,
        ip_address: Some("10.10.0.2".to_owned()),
        is_visible: true,
    })
    .await?;

    // Non-owner blocked (404 via InvitationPolicy) and cross-invitation wish IDs blocked
    app.patch(format!("/invitations/{}/wishes/mode", inv.id))
        .acting_as(&other_user)
        .header("accept", "application/json")
        .json(json!({ "auto_approve": false }))
        .await
        .assert_not_found();

    app.patch(format!("/invitations/{}/wishes/{}/visibility", inv.id, other_wish.id))
        .acting_as(&host)
        .header("accept", "application/json")
        .json(json!({ "is_visible": false }))
        .await
        .assert_not_found();

    app.delete(format!("/invitations/{}/wishes/{}", inv.id, other_wish.id))
        .acting_as(&host)
        .header("accept", "application/json")
        .await
        .assert_not_found();

    // Host opens moderation tab
    app.get(format!("/invitations/{}/edit?tab=wishes", inv.id))
        .acting_as(&host)
        .await
        .assert_ok()
        .assert_see("Moderasi Ucapan")
        .assert_see("Tamu Awal");

    // Host toggles mode to Manual Moderation
    app.patch(format!("/invitations/{}/wishes/mode", inv.id))
        .acting_as(&host)
        .header("accept", "application/json")
        .json(json!({ "auto_approve": false }))
        .await
        .assert_ok()
        .assert_json_matches(|j| {
            j.equals("saved", true)
                .scope("state", |s| s.equals("wishes_auto_approve", false).etc())
                .etc()
        });

    assert!(!Invitation::find_or_fail(inv.id).await?.wishes_auto_approve);

    // Public guest submits new wish -> stays pending/hidden until approved
    app.post("/moderasi-host/wishes")
        .with_ip([10, 10, 0, 55])
        .header("accept", "application/json")
        .json(json!({
            "guest_name": "Tamu Antrean",
            "message": "Semoga langgeng selamanya.",
            "attendance": "hadir",
        }))
        .await
        .assert_status(201)
        .assert_json_matches(|j| j.equals("pending_moderation", true).etc());

    let pending_wish = Wish::query()
        .filter(Wish::invitation_id.eq(inv.id) & Wish::guest_name.eq("Tamu Antrean"))
        .first()
        .await?
        .expect("pending wish stored");
    assert!(!pending_wish.is_visible);

    app.get("/moderasi-host/wishes")
        .await
        .assert_ok()
        .assert_see("Tamu Awal")
        .assert_dont_see("Tamu Antrean");

    // Host approves pending wish -> visible publicly
    app.patch(format!("/invitations/{}/wishes/{}/visibility", inv.id, pending_wish.id))
        .acting_as(&host)
        .header("accept", "application/json")
        .json(json!({ "is_visible": true }))
        .await
        .assert_ok()
        .assert_json_matches(|j| {
            j.equals("saved", true)
                .scope("state", |s| {
                    s.equals("visible_count", 2).equals("hidden_count", 0).etc()
                })
                .etc()
        });

    app.get("/moderasi-host/wishes")
        .await
        .assert_ok()
        .assert_see("Tamu Antrean");

    // Host hides initial wish -> hidden publicly
    app.patch(format!("/invitations/{}/wishes/{}/visibility", inv.id, visible_wish.id))
        .acting_as(&host)
        .header("accept", "application/json")
        .json(json!({ "is_visible": false }))
        .await
        .assert_ok();

    app.get("/moderasi-host/wishes")
        .await
        .assert_ok()
        .assert_dont_see("Tamu Awal")
        .assert_see("Tamu Antrean");

    // Host deletes hidden wish permanently
    app.delete(format!("/invitations/{}/wishes/{}", inv.id, visible_wish.id))
        .acting_as(&host)
        .header("accept", "application/json")
        .await
        .assert_ok();

    assert!(Wish::find(visible_wish.id).await?.is_none());

    // Host toggles back to Auto-Approve
    app.patch(format!("/invitations/{}/wishes/mode", inv.id))
        .acting_as(&host)
        .header("accept", "application/json")
        .json(json!({ "auto_approve": true }))
        .await
        .assert_ok();
    assert!(Invitation::find_or_fail(inv.id).await?.wishes_auto_approve);

    Ok(())
}

#[laravel::test]
async fn admin_overview_dashboard_metrics_and_user_management_workflow(app: Application) -> laravel::Result<()> {
    app.seed(app::seeders::subscription_tiers).await;
    app.seed(app::seeders::categories).await;
    app.seed(app::seeders::templates).await;

    let admin = User::factory().admin().create().await?;
    let tpl = Template::first_where(Template::is_active.eq(true))
        .await?
        .expect("seeded template");
    let premium_tier = SubscriptionTier::first_where(SubscriptionTier::slug.eq("premium"))
        .await?
        .expect("premium tier");

    let user_a = create!(User {
        name: "Kukuh Pengantin",
        email: "kukuh-admin-test@example.com",
        password: "Password123",
        email_verified_at: laravel::now(),
        role: "user",
        is_active: true,
        subscription_tier_id: Some(premium_tier.id),
    })
    .await?;

    let _user_b = create!(User {
        name: "Sari Mempelai",
        email: "sari-admin-test@example.com",
        password: "Password123",
        email_verified_at: laravel::now(),
        role: "user",
        is_active: true,
    })
    .await?;

    create!(Invitation {
        user: &user_a,
        template: &tpl,
        slug: "undangan-kukuh-aktif",
        status: Invitation::STATUS_PUBLISHED,
        groom_name: "Kukuh",
        bride_name: "Ayu",
        music_enabled: false,
        wishes_auto_approve: true,
        published_at: Some(laravel::now()),
    })
    .await?;

    create!(Transaction {
        user_id: user_a.id,
        subscription_tier_id: premium_tier.id,
        midtrans_order_id: "BWA-PAID-001",
        amount: 99_000,
        status: Transaction::STATUS_SUCCESS,
    })
    .await?;

    create!(Transaction {
        user_id: user_a.id,
        subscription_tier_id: premium_tier.id,
        midtrans_order_id: "BWA-PEND-002",
        amount: 249_000,
        status: Transaction::STATUS_PENDING,
    })
    .await?;

    // Non-admin cannot access admin overview or user management routes
    app.get("/admin/dashboard").acting_as(&user_a).await.assert_forbidden();
    app.get("/admin/users").acting_as(&user_a).await.assert_forbidden();
    app.get(format!("/admin/users/{}", user_a.id))
        .acting_as(&user_a)
        .await
        .assert_forbidden();
    app.post(format!("/admin/users/{}/toggle-active", user_a.id))
        .acting_as(&user_a)
        .await
        .assert_forbidden();

    // Admin overview dashboard shows KPI cards (revenue excludes pending) and user table
    app.get("/admin/dashboard")
        .acting_as(&admin)
        .await
        .assert_ok()
        .assert_see("Total Revenue Midtrans")
        .assert_see("99.000")
        .assert_dont_see("348.000")
        .assert_see("Total Users")
        .assert_see("Undangan Aktif")
        .assert_see("Kukuh Pengantin");

    // Admin users search + detail view
    app.get("/admin/users?status=active&q=kukuh-admin-test")
        .acting_as(&admin)
        .await
        .assert_ok()
        .assert_see("Kukuh Pengantin")
        .assert_dont_see("Sari Mempelai");

    app.get(format!("/admin/users/{}", user_a.id))
        .acting_as(&admin)
        .await
        .assert_ok()
        .assert_see("Kukuh Pengantin")
        .assert_see("/undangan-kukuh-aktif")
        .assert_see("BWA-PAID-001");

    // Admin cannot self-deactivate
    app.post(format!("/admin/users/{}/toggle-active", admin.id))
        .acting_as(&admin)
        .header("accept", "application/json")
        .await
        .assert_invalid(&["user"]);
    assert!(User::find_or_fail(admin.id).await?.is_active);

    // Admin deactivates user_a
    app.post(format!("/admin/users/{}/toggle-active", user_a.id))
        .acting_as(&admin)
        .header("accept", "application/json")
        .await
        .assert_ok()
        .assert_json_matches(|j| j.equals("saved", true).equals("is_active", false).etc());

    let user_a_inactive = User::find_or_fail(user_a.id).await?;
    assert!(!user_a_inactive.is_active);

    // Deactivated user blocked at password login
    app.post("/login")
        .form([("email", "kukuh-admin-test@example.com"), ("password", "Password123")])
        .await
        .assert_invalid(&["email"])
        .assert_guest();

    // Deactivated user blocked at magic login
    let magic_link = url::temporary_signed_route(auth::magic_login, 15.minutes(), user_a_inactive.id)?;
    app.get(&magic_link).await.assert_redirect_to("/login").assert_guest();

    // Deactivated session kicked out from dashboard & JSON APIs
    app.get("/dashboard")
        .acting_as(&user_a_inactive)
        .await
        .assert_redirect_to("/login");

    app.get("/dashboard")
        .acting_as(&user_a_inactive)
        .header("accept", "application/json")
        .await
        .assert_forbidden();

    // Reactivating restores access
    app.post(format!("/admin/users/{}/toggle-active", user_a.id))
        .acting_as(&admin)
        .header("accept", "application/json")
        .await
        .assert_ok()
        .assert_json_matches(|j| j.equals("saved", true).equals("is_active", true).etc());

    let user_a_restored = User::find_or_fail(user_a.id).await?;
    assert!(user_a_restored.is_active);

    app.post("/login")
        .form([("email", "kukuh-admin-test@example.com"), ("password", "Password123")])
        .await
        .assert_redirect_to("/dashboard");

    Ok(())
}
