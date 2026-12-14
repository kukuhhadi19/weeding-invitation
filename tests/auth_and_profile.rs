use app::mail::MagicLoginMail;
use app::models::{SubscriptionTier, User};
use laravel::auth::{MustVerifyEmail, VerificationEmail};
use laravel::mail;
use laravel::model::create;
use laravel::testing::prelude::*;

#[laravel::test]
async fn user_can_register_and_receives_free_tier_and_verification_email(app: Application) -> laravel::Result<()> {
    app.seed(app::seeders::subscription_tiers).await;
    let mail = mail::fake();

    let response = app
        .post("/register")
        .form([
            ("name", "Ani Putri"),
            ("email", "ani@example.com"),
            ("password", "SecretPass123"),
            ("password_confirmation", "SecretPass123"),
        ])
        .await;

    response.assert_redirect_to("/dashboard");

    let user = User::first_where(User::email.eq("ani@example.com"))
        .await?
        .expect("registered user exists");
    let free = SubscriptionTier::first_where(SubscriptionTier::slug.eq("free"))
        .await?
        .expect("free tier exists");

    assert_eq!(user.role, "user");
    assert_eq!(user.subscription_tier_id, Some(free.id));
    assert!(!user.has_verified_email());

    mail.assert_queued::<VerificationEmail>();

    Ok(())
}

#[laravel::test]
async fn user_can_login_with_password_and_request_magic_link(app: Application) -> laravel::Result<()> {
    let user = create!(User {
        name: "Budi",
        email: "budi@example.com",
        password: "Password123",
        email_verified_at: laravel::now(),
        role: "user",
    })
    .await?;

    app.post("/login")
        .form([("email", "budi@example.com"), ("password", "WrongPass999")])
        .await
        .assert_invalid(&["email"]);

    app.post("/login")
        .form([("email", "budi@example.com"), ("password", "Password123")])
        .await
        .assert_redirect_to("/dashboard")
        .assert_authenticated_as(&user);

    app.post("/logout").acting_as(&user).await.assert_redirect_to("/");

    let mail = mail::fake();
    app.post("/login/magic")
        .form([("email", "budi@example.com")])
        .await
        .assert_redirect();

    let sent = mail.sent::<MagicLoginMail>();
    assert_eq!(sent.len(), 1);
    let magic_url = sent[0].mailable().url.clone();

    app.get(&magic_url)
        .await
        .assert_redirect_to("/dashboard")
        .assert_authenticated_as(&user);

    app.get("/login/magic/1?signature=invalid").await.assert_forbidden();

    Ok(())
}

#[laravel::test]
async fn profile_update_and_role_guards_work(app: Application) -> laravel::Result<()> {
    let user = User::factory().create().await?;

    app.get("/admin/dashboard").acting_as(&user).await.assert_forbidden();

    app.patch("/profile")
        .acting_as(&user)
        .form([("name", "Nama Baru"), ("email", "baru@example.com")])
        .await
        .assert_redirect();

    let refreshed = User::find_or_fail(user.id).await?;
    assert_eq!(refreshed.name, "Nama Baru");
    assert_eq!(refreshed.email, "baru@example.com");
    assert!(!refreshed.has_verified_email());

    let admin = User::factory().admin().create().await?;
    app.get("/admin/dashboard")
        .acting_as(&admin)
        .await
        .assert_ok()
        .assert_view_is("admin.dashboard");

    Ok(())
}

#[laravel::test]
async fn all_auth_dashboard_and_admin_views_render_without_template_errors(app: Application) -> laravel::Result<()> {
    app.seed(app::seeders::templates).await;
    app.seed(app::seeders::subscription_tiers).await;

    for guest_route in [
        "/login",
        "/register",
        "/forgot-password",
        "/reset-password/tok?email=a@b.com",
    ] {
        app.get(guest_route).await.assert_ok();
    }

    let unverified = User::factory().unverified().create().await?;
    app.get("/verify-email")
        .acting_as(&unverified)
        .await
        .assert_ok()
        .assert_view_is("auth.verify-email");

    let user = User::factory().create().await?;
    for user_route in [
        "/dashboard",
        "/invitations",
        "/invitations/create",
        "/profile",
        "/confirm-password",
    ] {
        app.get(user_route).acting_as(&user).await.assert_ok();
    }

    let admin = User::factory().admin().create().await?;
    for admin_route in ["/admin/dashboard", "/admin/categories", "/admin/templates"] {
        app.get(admin_route).acting_as(&admin).await.assert_ok();
    }

    Ok(())
}
