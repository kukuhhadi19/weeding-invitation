use app::models::{Category, Invitation, Template, ThemeConfig, User};
use app::services::theme_config;
use laravel::http::client::Attachment;
use laravel::model::create;
use laravel::storage;
use laravel::testing::prelude::*;

fn tiny_png_bytes() -> Vec<u8> {
    let img = image::DynamicImage::new_rgb8(32, 32);
    let mut cursor = std::io::Cursor::new(Vec::new());
    img.write_to(&mut cursor, image::ImageFormat::Png).expect("encode png");
    cursor.into_inner()
}

#[laravel::test]
async fn admin_can_manage_categories_with_delete_protection(app: Application) -> laravel::Result<()> {
    let admin = User::factory().admin().create().await?;

    app.post("/admin/categories")
        .acting_as(&admin)
        .form([
            ("name", "Kategori Elegan"),
            ("slug", "kategori-elegan"),
            ("is_active", "1"),
            ("sort_order", "5"),
        ])
        .await
        .assert_redirect_to("/admin/categories");

    let cat = Category::first_where(Category::slug.eq("kategori-elegan"))
        .await?
        .expect("category created");

    // Duplicate slug rejected
    app.post("/admin/categories")
        .acting_as(&admin)
        .form([("name", "Dup"), ("slug", "kategori-elegan")])
        .await
        .assert_invalid(&["slug"]);

    app.post(format!("/admin/categories/{}/toggle", cat.id))
        .acting_as(&admin)
        .await
        .assert_redirect();
    assert!(!Category::find_or_fail(cat.id).await?.is_active);

    // Block deletion when template depends on category
    create!(Template {
        category_id: cat.id,
        name: "TPL Uji",
        slug: "tpl-uji",
        template_key: "tpl-uji",
        blade_path: "invitation-templates.classic-floral",
        theme_config: ThemeConfig::default(),
    })
    .await?;

    app.delete(format!("/admin/categories/{}", cat.id))
        .acting_as(&admin)
        .await
        .assert_redirect();
    assert!(Category::find(cat.id).await?.is_some());

    Ok(())
}

#[laravel::test]
async fn admin_template_studio_suggests_palettes_and_enforces_delete_guard(app: Application) -> laravel::Result<()> {
    let disk = storage::fake("public")?;
    let admin = User::factory().admin().create().await?;
    let cat = Category::factory().create().await?;

    let suggest = app
        .post("/admin/templates/suggest")
        .acting_as(&admin)
        .header("accept", "application/json")
        .json(json!({ "primary_color": "#2F5D50" }))
        .await;

    suggest.assert_ok().assert_json_matches(|j| {
        j.scope("suggestion", |s| {
            s.equals("blade_path", "invitation-templates.rustic-garden").etc()
        })
        .etc()
    });

    assert_eq!(
        theme_config::suggest_template_for_primary_color("#1E293B").blade_path,
        "invitation-templates.modern-minimalist"
    );

    let cat_id_str = cat.id.to_string();
    app.post("/admin/templates")
        .acting_as(&admin)
        .attach("thumbnail", Attachment::from_data(tiny_png_bytes(), "thumb.png"))
        .form([
            ("category_id", cat_id_str.as_str()),
            ("name", "Studio Sage Baru"),
            ("slug", "studio-sage-baru"),
            ("template_key", "studio-sage-baru"),
            ("blade_path", "invitation-templates.rustic-garden"),
            ("is_active", "1"),
            ("is_premium", "1"),
            ("primary_color", "#2F5D50"),
            ("secondary_color", "#ECFDF5"),
            ("accent_color", "#5C8D7B"),
            ("font_heading", "Lora"),
            ("font_body", "Lato"),
            ("background_pattern", "botanical-01"),
            ("button_style", "pill"),
            ("button_color", "#2F5D50"),
            ("button_text_color", "#FFFFFF"),
            ("section_divider", "curve"),
        ])
        .await
        .assert_redirect_to("/admin/templates");

    let created = Template::first_where(Template::slug.eq("studio-sage-baru"))
        .await?
        .expect("template saved");
    let thumb_path = created.thumbnail_path.clone().expect("thumbnail uploaded");
    disk.assert_exists(&thumb_path).await;

    app.get(format!("/admin/templates/{}/preview", created.id))
        .acting_as(&admin)
        .await
        .assert_ok()
        .assert_see("Dina Lestari");

    // In-use template cannot be deleted
    let user = User::factory().create().await?;
    create!(Invitation {
        user_id: user.id,
        template_id: created.id,
        slug: "locked-delete-check",
        status: Invitation::STATUS_DRAFT,
        groom_name: "Raka",
        bride_name: "Dina",
    })
    .await?;

    app.delete(format!("/admin/templates/{}", created.id))
        .acting_as(&admin)
        .await
        .assert_redirect();
    assert!(Template::find(created.id).await?.is_some());

    Ok(())
}
