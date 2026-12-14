use app::models::{Category, Template, ThemeConfig, User};
use laravel::model::create;
use laravel::testing::prelude::*;

#[laravel::test]
async fn catalog_filters_templates_and_renders_all_four_layouts(app: Application) -> laravel::Result<()> {
    app.seed(app::seeders::templates).await;
    let user = User::factory().create().await?;

    app.get("/templates")
        .acting_as(&user)
        .await
        .assert_ok()
        .assert_view_is("templates.index")
        .assert_see("Classic Floral Ivory")
        .assert_see("Modern Minimalist Nordic");

    app.get("/templates?tier=free")
        .acting_as(&user)
        .await
        .assert_ok()
        .assert_see("Classic Floral Ivory")
        .assert_dont_see("Kirana Adat Nusantara");

    // Inactive template stays hidden from user catalog and preview
    let cat = Category::query().first().await?.expect("category seeded");
    create!(Template {
        category_id: cat.id,
        name: "Tersembunyi",
        slug: "tersembunyi",
        template_key: "tersembunyi",
        blade_path: "invitation-templates.classic-floral",
        is_active: false,
        theme_config: ThemeConfig::default(),
    })
    .await?;

    app.get("/templates/tersembunyi/preview")
        .acting_as(&user)
        .await
        .assert_not_found();

    for slug in [
        "classic-floral-ivory",
        "modern-minimalist-nordic",
        "kirana-adat-nusantara",
        "rustic-botanical-sage",
    ] {
        app.get(format!("/templates/{slug}/preview?viewport=mobile"))
            .acting_as(&user)
            .await
            .assert_ok()
            .assert_view_is("templates.preview");

        app.get(format!("/templates/{slug}/render"))
            .acting_as(&user)
            .await
            .assert_ok()
            .assert_see("Raka Pratama")
            .assert_see("Dina Lestari");
    }

    Ok(())
}
