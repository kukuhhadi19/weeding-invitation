mod admin_user;
mod categories;
mod subscription_tiers;
mod templates;

pub use admin_user::admin_user;
pub use categories::categories;
pub use subscription_tiers::subscription_tiers;
pub use templates::templates;

use laravel::db::seeder;

#[seeder(default, without_events)]
pub async fn database() -> laravel::Result<()> {
    subscription_tiers().await?;
    admin_user().await?;
    categories().await?;
    templates().await?;

    Ok(())
}
