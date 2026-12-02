<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Template;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class TemplateSeeder extends Seeder
{
    /**
     * Seed default Indonesian wedding invitation templates with locked themeConfig JSON.
     */
    public function run(): void
    {
        $fallbackCategory = Category::ordered()->first();

        if (! $fallbackCategory) {
            $this->call(CategorySeeder::class);
            $fallbackCategory = Category::ordered()->first();
        }

        $categoryBySlug = Category::all()->keyBy('slug');

        $templates = [
            [
                'name' => 'Classic Floral Ivory',
                'slug' => 'classic-floral-ivory',
                'category_slug' => 'klasik',
                'blade_path' => 'invitation-templates.classic-floral',
                'is_premium' => false,
                'is_active' => true,
                'theme_config' => [
                    'primaryColor' => '#8B5E3C',
                    'secondaryColor' => '#F5E6D3',
                    'accentColor' => '#D4A574',
                    'fontHeading' => 'Playfair Display',
                    'fontBody' => 'Lexend Deca',
                    'backgroundPattern' => 'floral-01',
                    'buttonStyle' => 'rounded',
                    'buttonColor' => '#8B5E3C',
                    'buttonTextColor' => '#FFFFFF',
                    'sectionDivider' => 'wave',
                ],
            ],
            [
                'name' => 'Modern Minimalist Nordic',
                'slug' => 'modern-minimalist-nordic',
                'category_slug' => 'minimalis',
                'blade_path' => 'invitation-templates.modern-minimalist',
                'is_premium' => false,
                'is_active' => true,
                'theme_config' => [
                    'primaryColor' => '#165DFF',
                    'secondaryColor' => '#EFF2F7',
                    'accentColor' => '#080C1A',
                    'fontHeading' => 'Lexend Deca',
                    'fontBody' => 'Inter',
                    'backgroundPattern' => 'minimal-dots',
                    'buttonStyle' => 'pill',
                    'buttonColor' => '#165DFF',
                    'buttonTextColor' => '#FFFFFF',
                    'sectionDivider' => 'none',
                ],
            ],
            [
                'name' => 'Kirana Adat Nusantara',
                'slug' => 'kirana-adat-nusantara',
                'category_slug' => 'adat-tradisional',
                'blade_path' => 'invitation-templates.adat-nusantara',
                'is_premium' => true,
                'is_active' => true,
                'theme_config' => [
                    'primaryColor' => '#7C2D12',
                    'secondaryColor' => '#FEF3C7',
                    'accentColor' => '#D97706',
                    'fontHeading' => 'Cormorant Garamond',
                    'fontBody' => 'Plus Jakarta Sans',
                    'backgroundPattern' => 'batik-01',
                    'buttonStyle' => 'square',
                    'buttonColor' => '#7C2D12',
                    'buttonTextColor' => '#FFFFFF',
                    'sectionDivider' => 'arch',
                ],
            ],
            [
                'name' => 'Rustic Botanical Sage',
                'slug' => 'rustic-botanical-sage',
                'category_slug' => 'floral',
                'blade_path' => 'invitation-templates.rustic-garden',
                'is_premium' => true,
                'is_active' => true,
                'theme_config' => [
                    'primaryColor' => '#2F5D50',
                    'secondaryColor' => '#ECFDF5',
                    'accentColor' => '#5C8D7B',
                    'fontHeading' => 'Lora',
                    'fontBody' => 'Lato',
                    'backgroundPattern' => 'botanical-01',
                    'buttonStyle' => 'pill',
                    'buttonColor' => '#2F5D50',
                    'buttonTextColor' => '#FFFFFF',
                    'sectionDivider' => 'curve',
                ],
            ],
        ];

        foreach ($templates as $data) {
            $category = $categoryBySlug->get($data['category_slug']) ?? $fallbackCategory;

            Template::updateOrCreate(
                ['slug' => $data['slug']],
                [
                    'category_id' => $category->id,
                    'name' => $data['name'],
                    'template_key' => Str::slug($data['slug'], '_'),
                    'blade_path' => $data['blade_path'],
                    'is_premium' => $data['is_premium'],
                    'is_active' => $data['is_active'],
                    'theme_config' => $data['theme_config'],
                ]
            );
        }
    }
}
