use laravel::auth::Auth;
use laravel::hash::Password;
use laravel::model::update;
use laravel::prelude::*;
use laravel::time::Timestamp;
use laravel::validation::invalid;
use laravel::view::View;

use crate::models::User;

#[laravel::input]
#[validate(authenticated)]
pub struct UpdateProfileForm {
    #[validate(required, max_length(255))]
    name: String,
    #[transform(lowercase)]
    #[validate(required, email)]
    email: String,
}

#[laravel::input]
#[validate(authenticated)]
pub struct UpdatePasswordForm {
    #[validate(required, current_password)]
    current_password: Password,
    #[validate(required, password, confirmed)]
    password: Password,
}

#[laravel::input]
#[validate(authenticated)]
pub struct DeleteAccountForm {
    #[validate(required, current_password)]
    password: Password,
}

pub async fn show(user: Authenticated<User>) -> View {
    view("profile", data! { user => &*user })
}

pub async fn update_profile(
    Authenticated(mut user): Authenticated<User>,
    Valid(form): Valid<UpdateProfileForm>,
) -> laravel::Result<Redirect> {
    let email_taken = User::query()
        .filter(User::email.eq(&form.email) & User::id.ne(user.id))
        .exists()
        .await?;

    if email_taken {
        invalid!(email => "Alamat email ini sudah digunakan akun lain.");
    }

    let next_verified_at: Option<Timestamp> = if user.email == form.email {
        user.email_verified_at
    } else {
        None
    };

    update!(user {
        name: &form.name,
        email: &form.email,
        email_verified_at: next_verified_at,
    })
    .await?;

    Ok(Redirect::back().with("status", "profile-updated"))
}

pub async fn update_password(auth: Auth<User>, Valid(form): Valid<UpdatePasswordForm>) -> laravel::Result<Redirect> {
    auth.update_password(&form.password).await?;

    Ok(Redirect::back().with("status", "password-updated"))
}

pub async fn destroy(
    auth: Auth<User>,
    Authenticated(user): Authenticated<User>,
    Valid(_form): Valid<DeleteAccountForm>,
) -> laravel::Result<Redirect> {
    user.delete().await?;
    auth.logout().await?;

    Ok(Redirect::to("/"))
}
