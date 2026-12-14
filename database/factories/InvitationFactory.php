<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Invitation;
use App\Models\Template;
use App\Models\User;
use App\Services\ThemeConfigService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invitation>
 */
class InvitationFactory extends Factory
{
    protected $model = Invitation::class;

    public function definition(): array
    {
        $groomNickname = fake()->firstNameMale();
        $brideNickname = fake()->firstNameFemale();
        $slugBase = Str::slug($groomNickname.'-'.$brideNickname);

        return [
            'user_id' => User::factory(),
            'template_id' => function (): int {
                $existingId = Template::query()->value('id');
                if ($existingId) {
                    return (int) $existingId;
                }

                $category = Category::query()->first() ?? Category::create([
                    'name' => 'Floral Elegan',
                    'slug' => 'floral',
                    'is_active' => true,
                    'sort_order' => 1,
                ]);

                $template = Template::create([
                    'category_id' => $category->id,
                    'name' => 'Classic Floral Ivory',
                    'slug' => 'classic-floral-ivory-'.strtolower(Str::random(4)),
                    'template_key' => 'classic-floral-ivory-'.strtolower(Str::random(4)),
                    'blade_path' => 'invitation-templates.classic-floral',
                    'is_premium' => false,
                    'is_active' => true,
                    'theme_config' => app(ThemeConfigService::class)->defaultConfig(),
                ]);

                return (int) $template->id;
            },
            'slug' => $slugBase.'-'.strtolower(Str::random(5)),
            'status' => Invitation::STATUS_DRAFT,
            'groom_name' => $groomNickname.' '.fake()->lastName(),
            'groom_nickname' => $groomNickname,
            'groom_parents' => 'Putra dari Bpk. '.fake()->name('male').' & Ibu '.fake()->name('female'),
            'bride_name' => $brideNickname.' '.fake()->lastName(),
            'bride_nickname' => $brideNickname,
            'bride_parents' => 'Putri dari Bpk. '.fake()->name('male').' & Ibu '.fake()->name('female'),
            'couple_story_intro' => 'Dan di antara tanda-tanda kebesaran-Nya ialah Dia menciptakan pasangan-pasangan untukmu agar kamu cenderung dan merasa tenteram kepadanya.',
            'gift_info' => null,
            'music_enabled' => false,
            'music_url' => null,
            'wishes_auto_approve' => true,
            'last_autosaved_at' => now(),
            'published_at' => null,
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => [
            'status' => Invitation::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn () => [
            'status' => Invitation::STATUS_ARCHIVED,
        ]);
    }
}
