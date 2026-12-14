use laravel::foundation::ApplicationBuilder;
use laravel::validation::PasswordRule;
use laravel::{Application, model};

use crate::http::middleware::share_view_auth;
use crate::models::User;
use crate::routes;
use crate::services::subscription;

laravel::db::migrations!(fn migrations = "database/migrations");

pub fn configure() -> ApplicationBuilder {
    Application::configure()
        .with_migrations(migrations())
        .with_schema(laravel::db::schema!("database/schema"))
        .with_auth(|auth, _| {
            auth.session::<model::Users<User>>();
        })
        .with_services(|app| {
            app.instance(PasswordRule::min(8).letters().mixed_case().numbers());
        })
        .with_views(|views, config| {
            views.share("app_name", config.app.name.clone());
            views.minijinja(|env| {
                env.add_function("current_year", || laravel::now().year());
                env.add_filter("idr", |amount: i64| subscription::format_idr(amount));
                env.add_filter("storage_url", |path: &str| {
                    let trimmed = path.trim();
                    if trimmed.starts_with("http://") || trimmed.starts_with("https://") || trimmed.starts_with('/') {
                        trimmed.to_owned()
                    } else {
                        format!("/storage/{}", trimmed.trim_start_matches('/'))
                    }
                });
            });
        })
        .with_routing(|routing, _| {
            routing
                .web(routes::web::routes)
                .api(routes::api::routes)
                .channels(routes::channels::routes)
                .health("/up");
        })
        .with_middleware(|middleware, _| {
            middleware.web(|web| {
                web.append(share_view_auth);
            });
        })
}

pub fn create() -> Application {
    configure().create()
}
