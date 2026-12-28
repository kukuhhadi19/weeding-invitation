use laravel::db::seeder;
use laravel::model::create;

use crate::models::Category;

#[seeder(without_events)]
pub async fn categories() -> laravel::Result<()> {
    let items = [
        (
            "Klasik",
            "klasik",
            "Desain undangan klasik elegan dengan tipografi serif formal dan ornamen abadi.",
            "crown",
            1,
        ),
        (
            "Modern",
            "modern",
            "Tata letak kontemporer yang bersih, ringkas, dan menonjolkan foto pasangan.",
            "sparkles",
            2,
        ),
        (
            "Floral",
            "floral",
            "Hiasan ilustrasi bunga lembut dan warna pastel romantis untuk akad dan resepsi.",
            "flower",
            3,
        ),
        (
            "Minimalis",
            "minimalis",
            "Konsep monokrom dan whitespace lega agar informasi acara mudah dibaca tamu.",
            "layout",
            4,
        ),
        (
            "Adat Tradisional",
            "adat-tradisional",
            "Sentuhan budaya Nusantara seperti Jawa, Sunda, Minang, dan Bali dengan aksen emas.",
            "landmark",
            5,
        ),
        (
            "Interaktif",
            "interaktif",
            "Tema undangan interaktif bergaya permainan desa Nusantara 16-bit dengan eksplorasi landmark.",
            "gamepad-2",
            6,
        ),
    ];

    for (name, slug, description, icon, sort_order) in items {
        Category::update_or_create(
            Category::slug.eq(slug),
            create!(Category {
                name,
                description,
                icon,
                sort_order,
                is_active: true,
                ..
            }),
        )
        .await?;
    }

    Ok(())
}
