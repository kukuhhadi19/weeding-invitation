use laravel::testing::prelude::*;

#[laravel::test]
async fn the_welcome_page_renders(app: Application) {
    app.get("/")
        .await
        .assert_ok()
        .assert_see("keanggunan digital")
        .assert_see("loginModalTitle")
        .assert_see("signupModalTitle");
}

#[laravel::test]
async fn the_welcome_page_renders_seeded_templates_and_pricing(app: Application) {
    app.seed(app::seeders::subscription_tiers).await;
    app.seed(app::seeders::categories).await;
    app.seed(app::seeders::templates).await;

    app.get("/")
        .await
        .assert_ok()
        .assert_see("Template indah untuk setiap tema")
        .assert_see("Harga sederhana &amp; transparan")
        .assert_see("Paling Populer")
        .assert_see("Classic Floral")
        .assert_see("Enterprise");
}
