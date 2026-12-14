<?php

namespace Database\Factories;

use App\Models\Invitation;
use App\Models\LoveStory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoveStory>
 */
class LoveStoryFactory extends Factory
{
    protected $model = LoveStory::class;

    public function definition(): array
    {
        return [
            'invitation_id' => Invitation::factory(),
            'title' => fake()->randomElement([
                'Pertama Bertemu',
                'Mulai Berkomitmen',
                'Lamaran Keluarga',
            ]),
            'story_date' => fake()->dateTimeBetween('-4 years', '-1 month')->format('Y-m-d'),
            'description' => fake()->sentence(14),
            'photo_path' => null,
            'sort_order' => 0,
        ];
    }
}
