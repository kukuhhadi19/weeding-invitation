use laravel::auth::{Auth, EmailVerification, InvalidVerificationLink, MustVerifyEmail, Passwords};
use laravel::hash::Password;
use laravel::mail;
use laravel::model::{create, update};
use laravel::prelude::*;
use laravel::url::{self, InvalidSignature};
use laravel::validation::invalid;
use laravel::view::View;

use crate::http::handlers::{admin, dashboard};
use crate::mail::MagicLoginMail;
use crate::models::{SubscriptionTier, User};

#[laravel::input]
#[validate(anyone)]
pub struct LoginForm {
    #[transform(lowercase)]
    #[validate(required, email)]
    email: String,
    #[validate(required)]
    password: Password,
    #[serde(default)]
    remember: bool,
}

#[laravel::input]
#[validate(anyone)]
pub struct RegisterForm {
    #[validate(required, max_length(255))]
    name: String,
    #[transform(lowercase)]
    #[validate(required, email, unique(User::email))]
    email: String,
    #[validate(required, password, confirmed)]
    password: Password,
}

#[laravel::input]
#[validate(anyone)]
pub struct MagicLinkForm {
    #[transform(lowercase)]
    #[validate(required, email)]
    email: String,
}

#[laravel::input]
#[validate(anyone)]
pub struct ForgotPasswordForm {
    #[transform(lowercase)]
    #[validate(required, email)]
    email: String,
}

#[laravel::query]
pub struct ResetPasswordQuery {
    #[default]
    email: String,
}

#[laravel::input]
#[validate(anyone)]
pub struct ResetPasswordForm {
    #[validate(required)]
    token: String,
    #[transform(lowercase)]
    #[validate(required, email)]
    email: String,
    #[validate(required, password, confirmed)]
    password: Password,
}

#[laravel::input]
#[validate(authenticated)]
pub struct ConfirmPasswordForm {
    #[validate(required, current_password)]
    password: Password,
}

#[laravel::auth::page(login)]
pub async fn show_login() -> View {
    view("auth.login", data! {})
}

pub async fn login(auth: Auth<User>, Valid(form): Valid<LoginForm>) -> laravel::Result<Redirect> {
    let Some(user) = auth.validate(&form.email, &form.password).await? else {
        invalid!(email => "Email atau kata sandi tidak sesuai dengan catatan kami.");
    };

    if !user.is_active {
        invalid!(email => "Akun Anda telah dinonaktifkan oleh administrator.");
    }

    auth.login(&user).remember(form.remember).await?;

    Ok(redirect_for_user(&user))
}

pub async fn show_register() -> View {
    view("auth.register", data! {})
}

pub async fn register(
    auth: Auth<User>,
    verification: EmailVerification<User>,
    Valid(form): Valid<RegisterForm>,
) -> laravel::Result<Redirect> {
    let free_tier_id = SubscriptionTier::first_where(SubscriptionTier::slug.eq("free"))
        .await?
        .map(|tier| tier.id);

    let user = create!(User {
        name: &form.name,
        email: &form.email,
        password: &form.password,
        role: "user",
        is_active: true,
        subscription_tier_id: free_tier_id,
    })
    .await?;

    auth.login(&user).await?;
    verification.send_link(&user).await?;

    Ok(redirect!(dashboard::show))
}

pub async fn send_magic_link(Valid(form): Valid<MagicLinkForm>) -> laravel::Result<Redirect> {
    if let Some(user) = User::first_where(User::email.eq(&form.email)).await? {
        let magic_url = url::temporary_signed_route(magic_login, 15.minutes(), user.id)?;
        let app_name = laravel::config().app.name.clone();

        mail::to(&user)
            .send(MagicLoginMail {
                app_name,
                user_name: user.name.clone(),
                url: magic_url,
                expires_minutes: 15,
            })
            .await?;
    }

    Ok(Redirect::back().with(
        "status",
        "Jika email terdaftar, tautan masuk instan telah dikirim ke kotak masuk Anda.",
    ))
}

pub async fn magic_login(
    auth: Auth<User>,
    Params(user_id): Params<i64>,
    request: Request,
) -> laravel::Result<Redirect> {
    laravel::abort_unless(request.has_valid_signature(), 403)?;

    let mut user = User::find_or_fail(user_id).await?;
    if !user.is_active {
        return Ok(Redirect::to("/login").with("error", "Akun Anda telah dinonaktifkan oleh administrator."));
    }
    if !user.has_verified_email() {
        let now = laravel::now().timestamp();
        update!(user {
            email_verified_at: Some(now),
        })
        .await?;
    }

    auth.login(&user).await?;

    Ok(redirect_for_user(&user))
}

pub async fn logout(auth: Auth<User>) -> laravel::Result<Redirect> {
    auth.logout().await?;

    Ok(Redirect::to("/"))
}

#[laravel::auth::page(verification_notice)]
pub async fn verification_notice(user: Authenticated<User>) -> Response {
    if user.has_verified_email() {
        return redirect_for_user(&user).into_response();
    }

    view("auth.verify-email", data! { email => &user.email }).into_response()
}

pub async fn verification_resend(
    user: Authenticated<User>,
    verification: EmailVerification<User>,
) -> laravel::Result<Redirect> {
    if user.has_verified_email() {
        return Ok(redirect_for_user(&user));
    }

    verification.send_link(&user).await?;

    Ok(Redirect::back().with("status", "Tautan verifikasi baru telah dikirim ke alamat email Anda."))
}

#[laravel::auth::page(verify_email)]
pub async fn verify_email(
    user: Authenticated<User>,
    verification: EmailVerification<User>,
) -> laravel::Result<Redirect> {
    if let Err(error) = verification.verify().await {
        if error.is::<InvalidSignature>() || error.is::<InvalidVerificationLink>() {
            return Ok(redirect!(verification_notice).with(
                "status",
                "Tautan verifikasi sudah kedaluwarsa atau tidak valid. Silakan minta tautan baru.",
            ));
        }
        return Err(error);
    }

    Ok(redirect_for_user(&user).with("status", "Email Anda berhasil diverifikasi!"))
}

pub async fn show_forgot_password() -> View {
    view("auth.forgot-password", data! {})
}

pub async fn send_reset_link(
    passwords: Passwords<User>,
    Valid(form): Valid<ForgotPasswordForm>,
) -> laravel::Result<Redirect> {
    passwords.send_reset_link(&form.email).await?;

    Ok(Redirect::back().with(
        "status",
        "Jika alamat email terdaftar, tautan atur ulang kata sandi telah dikirimkan.",
    ))
}

#[laravel::auth::page(reset_password)]
pub async fn show_reset_password(
    Params(token): Params<String>,
    Query(ResetPasswordQuery { email }): Query<ResetPasswordQuery>,
) -> View {
    view("auth.reset-password", data! { token, email })
}

pub async fn reset_password(
    passwords: Passwords<User>,
    Valid(form): Valid<ResetPasswordForm>,
) -> laravel::Result<Redirect> {
    passwords.reset(&form.email, &form.token, &form.password).await?;

    Ok(redirect!(show_login).with("status", "Kata sandi Anda berhasil diatur ulang. Silakan masuk."))
}

pub async fn show_confirm_password() -> View {
    view("auth.confirm-password", data! {})
}

pub async fn confirm_password(Valid(_form): Valid<ConfirmPasswordForm>) -> laravel::Result<Redirect> {
    Ok(Redirect::intended(dashboard::show, ()))
}

fn redirect_for_user(user: &User) -> Redirect {
    if user.is_admin() {
        Redirect::intended(admin::dashboard::show, ())
    } else {
        Redirect::intended(dashboard::show, ())
    }
}
