use laravel::mail::Mailable;

#[derive(Mailable)]
#[mail(subject = "Tautan Masuk Instan - {app_name}", view = "mail.magic-login")]
pub struct MagicLoginMail {
    pub app_name: String,
    pub user_name: String,
    pub url: String,
    pub expires_minutes: u32,
}
