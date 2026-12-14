<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\Invitation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    protected $model = Event::class;

    public function definition(): array
    {
        return [
            'invitation_id' => Invitation::factory(),
            'type' => Event::TYPE_AKAD,
            'title' => 'Akad Nikah',
            'event_date' => now()->addWeeks(2)->toDateString(),
            'start_time' => '08:00',
            'end_time' => '10:00',
            'venue_name' => 'Masjid Agung Al-Azhar',
            'venue_address' => 'Jl. Sisingamangaraja No. 1, Kebayoran Baru, Jakarta Selatan',
            'maps_embed_url' => '-6.2353, 106.7989',
            'is_active' => true,
        ];
    }

    public function akad(): static
    {
        return $this->state(fn () => [
            'type' => Event::TYPE_AKAD,
            'title' => 'Akad Nikah',
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]);
    }

    public function resepsi(): static
    {
        return $this->state(fn () => [
            'type' => Event::TYPE_RESEPSI,
            'title' => 'Resepsi Pernikahan',
            'start_time' => '11:00',
            'end_time' => '14:00',
            'venue_name' => 'Balai Kartini Grand Ballroom',
            'venue_address' => 'Jl. Gatot Subroto Kav. 37, Kuningan, Jakarta Selatan',
        ]);
    }

    public function past(int $daysAgo = 3): static
    {
        return $this->state(fn () => [
            'event_date' => now()->subDays($daysAgo)->toDateString(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => [
            'is_active' => false,
        ]);
    }
}
