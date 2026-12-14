<?php

namespace Database\Factories;

use App\Models\GalleryPhoto;
use App\Models\Invitation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GalleryPhoto>
 */
class GalleryPhotoFactory extends Factory
{
    protected $model = GalleryPhoto::class;

    public function definition(): array
    {
        return [
            'invitation_id' => Invitation::factory(),
            'photo_path' => 'invitations/sample/photo-'.fake()->unique()->numberBetween(1, 99999).'.webp',
            'caption' => fake()->optional()->sentence(4),
            'sort_order' => 0,
        ];
    }
}
