use laravel::auth::Auth;
use laravel::http::{Next, middleware};
use laravel::prelude::*;

use crate::models::User;
use crate::services::subscription;

#[middleware]
pub async fn share_view_auth(auth: Auth<User>, request: Request, next: Next) -> laravel::Result<Response> {
    let path = request.path().to_owned();
    laravel::view::share("current_path", path);

    if let Ok(Some(user)) = auth.user().await {
        let initials = build_initials(&user.name);
        let quota = subscription::get_quota_summary(&user, None).await.ok();

        laravel::view::share("auth_user", user);
        laravel::view::share("auth_initials", initials);
        laravel::view::share("auth_quota", quota);
    } else {
        laravel::view::share("auth_user", None::<User>);
        laravel::view::share("auth_initials", String::new());
        laravel::view::share("auth_quota", None::<subscription::QuotaSummary>);
    }

    Ok(next.run(request).await)
}

#[middleware]
pub async fn ensure_active_user(auth: Auth<User>, request: Request, next: Next) -> laravel::Result<Response> {
    if let Some(user) = auth.user().await?
        && !user.is_active
    {
        let expects_json = request.expects_json();
        auth.logout().await?;

        if expects_json {
            laravel::abort!(403, "Akun Anda telah dinonaktifkan oleh administrator.");
        }

        return Ok(Redirect::to("/login")
            .with("error", "Akun Anda telah dinonaktifkan oleh administrator.")
            .into_response());
    }

    Ok(next.run(request).await)
}

#[middleware]
pub async fn ensure_admin(auth: Auth<User>, request: Request, next: Next) -> laravel::Result<Response> {
    let Some(user) = auth.user().await? else {
        laravel::abort!(403, "Anda tidak memiliki izin mengakses halaman ini.");
    };

    if !user.is_admin() {
        laravel::abort!(403, "Halaman ini khusus untuk administrator.");
    }

    Ok(next.run(request).await)
}

#[middleware]
pub async fn ensure_within_invitation_quota(
    auth: Auth<User>,
    request: Request,
    next: Next,
) -> laravel::Result<Response> {
    let Some(user) = auth.user().await? else {
        return Ok(Redirect::to("/login").into_response());
    };

    if subscription::has_reached_invitation_limit(&user).await? {
        if request.expects_json() {
            laravel::abort!(
                403,
                "Kuota undangan aktif Anda sudah penuh. Silakan upgrade paket untuk membuat undangan baru."
            );
        }

        return Ok(Redirect::to("/subscription")
            .with(
                "warning",
                "Kuota undangan aktif Anda sudah penuh. Silakan upgrade paket untuk membuat undangan baru.",
            )
            .into_response());
    }

    Ok(next.run(request).await)
}

fn build_initials(name: &str) -> String {
    let initials: String = name
        .split_whitespace()
        .filter_map(|part| part.chars().next())
        .take(2)
        .collect::<String>()
        .to_ascii_uppercase();

    if initials.is_empty() { "U".to_owned() } else { initials }
}
