<?php

use App\Models\Event;
use App\Models\Invitation;
use App\Models\SubscriptionTier;
use App\Models\Template;
use App\Models\User;
use App\Services\InvitationEventService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SubscriptionTierSeeder;
use Database\Seeders\TemplateSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use Livewire\Volt\Volt;

function createEventTestUser(string $tierSlug = 'free'): User
{
    $tier = SubscriptionTier::where('slug', $tierSlug)->first();

    return User::factory()->create([
        'role' => 'user',
        'subscription_tier_id' => $tier?->id,
        'email_verified_at' => now(),
    ]);
}

test('events migration defines required columns, unique type constraint, and cascades on invitation delete', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    expect(Schema::hasColumns('events', [
        'id',
        'invitation_id',
        'type',
        'title',
        'event_date',
        'start_time',
        'end_time',
        'venue_name',
        'venue_address',
        'maps_embed_url',
        'is_active',
    ]))->toBeTrue();

    $invitation = Invitation::factory()->create();
    $akad = Event::factory()->akad()->create(['invitation_id' => $invitation->id]);

    expect(fn () => Event::factory()->akad()->create(['invitation_id' => $invitation->id]))
        ->toThrow(QueryException::class);

    $invitation->delete();

    expect(Event::find($akad->id))->toBeNull();
});

test('user can schedule separate akad and resepsi events and preview them with embedded google maps', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $user = createEventTestUser('free');
    $template = Template::where('slug', 'classic-floral-ivory')->firstOrFail();
    $invitation = Invitation::factory()->create([
        'user_id' => $user->id,
        'template_id' => $template->id,
        'groom_name' => 'Bagas Pratama',
        'bride_name' => 'Larasati Dewi',
    ]);

    $futureDate = now()->addDays(14)->toDateString();

    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->call('setSection', 'events')
        ->assertSee('Akad Nikah / Pemberkatan')
        ->assertSee('Resepsi Pernikahan')
        ->set('events.akad.is_active', true)
        ->set('events.akad.title', 'Akad Nikah Suci')
        ->set('events.akad.event_date', $futureDate)
        ->set('events.akad.start_time', '08:00')
        ->set('events.akad.end_time', '10:00')
        ->set('events.akad.venue_name', 'Masjid Sunda Kelapa')
        ->set('events.akad.venue_address', 'Jl. Taman Sunda Kelapa No. 16, Menteng, Jakarta Pusat')
        ->set('events.akad.maps_embed_url', '-6.2019, 106.8323')
        ->set('events.resepsi.is_active', true)
        ->set('events.resepsi.title', 'Resepsi Malam')
        ->set('events.resepsi.event_date', $futureDate)
        ->set('events.resepsi.start_time', '19:00')
        ->set('events.resepsi.end_time', '21:30')
        ->set('events.resepsi.venue_name', 'Hotel Indonesia Kempinski')
        ->set('events.resepsi.venue_address', 'Jl. M.H. Thamrin No. 1, Jakarta Pusat')
        ->set('events.resepsi.maps_embed_url', 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3966.5')
        ->call('saveEvents')
        ->assertHasNoErrors()
        ->assertSee('Jadwal acara berhasil disimpan');

    expect($invitation->events()->count())->toBe(2);

    $this->actingAs($user)
        ->get(route('invitations.render', $invitation))
        ->assertOk()
        ->assertSee('Akad Nikah Suci')
        ->assertSee('Masjid Sunda Kelapa')
        ->assertSee('Resepsi Malam')
        ->assertSee('Hotel Indonesia Kempinski')
        ->assertSee('08:00 - 10:00 WIB')
        ->assertSee('19:00 - 21:30 WIB')
        ->assertSee('maps.google.com/maps?q=-6.2019%2C106.8323', false)
        ->assertSee('Buka Peta Lokasi');
});

test('user can disable one event while system prevents disabling both akad and resepsi', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $user = createEventTestUser('free');
    $invitation = Invitation::factory()->create(['user_id' => $user->id]);
    $futureDate = now()->addDays(10)->toDateString();

    // Disabling both events fails validation
    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->set('activeSection', 'events')
        ->set('events.akad.is_active', false)
        ->set('events.resepsi.is_active', false)
        ->call('saveEvents')
        ->assertHasErrors(['events']);

    // Disabling Akad while keeping Resepsi active succeeds
    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->set('activeSection', 'events')
        ->set('events.akad.is_active', false)
        ->set('events.resepsi.is_active', true)
        ->set('events.resepsi.title', 'Resepsi Keluarga')
        ->set('events.resepsi.event_date', $futureDate)
        ->set('events.resepsi.start_time', '12:00')
        ->set('events.resepsi.end_time', '')
        ->set('events.resepsi.venue_name', 'Pendopo Heritage')
        ->set('events.resepsi.venue_address', 'Jl. Malioboro No. 45, Yogyakarta')
        ->call('saveEvents')
        ->assertHasNoErrors();

    $this->actingAs($user)
        ->get(route('invitations.render', $invitation))
        ->assertOk()
        ->assertSee('Resepsi Keluarga')
        ->assertSee('12:00 WIB - Selesai')
        ->assertDontSee('Akad Nikah');
});

test('past event dates are rejected on creation while existing past-event drafts remain editable', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $user = createEventTestUser('free');
    $invitation = Invitation::factory()->create([
        'user_id' => $user->id,
        'groom_name' => 'Rama Wijaya',
        'bride_name' => 'Shinta Lestari',
    ]);

    $yesterday = now()->subDay()->toDateString();

    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->set('activeSection', 'events')
        ->set('events.akad.is_active', true)
        ->set('events.akad.event_date', $yesterday)
        ->set('events.akad.start_time', '08:00')
        ->set('events.akad.venue_name', 'Masjid Al-Ikhlas')
        ->set('events.akad.venue_address', 'Jl. Kemang Selatan No. 12, Jakarta')
        ->set('events.resepsi.is_active', false)
        ->call('saveEvents')
        ->assertHasErrors(['events.akad.event_date']);

    expect($invitation->events()->count())->toBe(0);

    // Pre-existing past event already persisted in DB still allows editing couple details
    Event::factory()->akad()->past(5)->create([
        'invitation_id' => $invitation->id,
        'is_active' => true,
    ]);

    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->set('groom_name', 'Rama Wijaya, S.H.')
        ->call('saveDraft')
        ->assertHasNoErrors();

    expect($invitation->fresh()->groom_name)->toBe('Rama Wijaya, S.H.');
});

test('google maps sanitizer extracts safe iframe embed url and blocks untrusted domains', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $service = app(InvitationEventService::class);

    $fromIframe = $service->parseMapsLocation('<iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12" width="600" height="450"></iframe>');
    expect($fromIframe['is_valid'])->toBeTrue()
        ->and($fromIframe['embed_url'])->toBe('https://www.google.com/maps/embed?pb=!1m18!1m12');

    $fromCoords = $service->parseMapsLocation(' -6.2088 , 106.8456 ');
    expect($fromCoords['is_valid'])->toBeTrue()
        ->and($fromCoords['embed_url'])->toContain('output=embed')
        ->and($fromCoords['external_url'])->toContain('-6.2088');

    expect($service->parseMapsLocation('javascript:alert(1)')['is_valid'])->toBeFalse();
    expect($service->parseMapsLocation('<iframe src="https://evil.example.com/maps/embed"></iframe>')['is_valid'])->toBeFalse();

    $user = createEventTestUser('free');
    $invitation = Invitation::factory()->create(['user_id' => $user->id]);

    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->set('activeSection', 'events')
        ->set('events.akad.is_active', true)
        ->set('events.akad.event_date', now()->addDays(5)->toDateString())
        ->set('events.akad.start_time', '09:00')
        ->set('events.akad.venue_name', 'Gedung Serbaguna')
        ->set('events.akad.venue_address', 'Jl. Sudirman No. 1, Bandung')
        ->set('events.akad.maps_embed_url', '<iframe src="https://untrusted-site.test/phish"></iframe>')
        ->set('events.resepsi.is_active', false)
        ->call('saveEvents')
        ->assertHasErrors(['events.akad.maps_embed_url']);
});

test('countdown targets nearest upcoming event and shows acara telah selesai after all events pass', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $user = createEventTestUser('free');
    $template = Template::where('slug', 'classic-floral-ivory')->firstOrFail();

    // Case 1: Both events in future -> nearest event (Akad) is countdown target
    $invitationUpcoming = Invitation::factory()->create([
        'user_id' => $user->id,
        'template_id' => $template->id,
    ]);

    Event::factory()->akad()->create([
        'invitation_id' => $invitationUpcoming->id,
        'title' => 'Akad Nikah Pagi',
        'event_date' => now()->addDays(5)->toDateString(),
        'start_time' => '08:00',
    ]);
    Event::factory()->resepsi()->create([
        'invitation_id' => $invitationUpcoming->id,
        'title' => 'Resepsi Siang',
        'event_date' => now()->addDays(5)->toDateString(),
        'start_time' => '13:00',
    ]);

    $this->actingAs($user)
        ->get(route('invitations.render', $invitationUpcoming))
        ->assertOk()
        ->assertSee('data-countdown-status="upcoming"', false)
        ->assertSee('Menuju Akad Nikah Pagi')
        ->assertSee('Hari')
        ->assertSee('Jam')
        ->assertSee('Menit')
        ->assertSee('Detik');

    // Case 2: Akad has passed, Resepsi still upcoming -> countdown targets Resepsi
    $invitationMidEvent = Invitation::factory()->create([
        'user_id' => $user->id,
        'template_id' => $template->id,
    ]);

    Event::factory()->akad()->past(1)->create([
        'invitation_id' => $invitationMidEvent->id,
        'title' => 'Akad Nikah Kemarin',
    ]);
    Event::factory()->resepsi()->create([
        'invitation_id' => $invitationMidEvent->id,
        'title' => 'Resepsi Akhir Pekan',
        'event_date' => now()->addDays(4)->toDateString(),
        'start_time' => '18:30',
    ]);

    $this->actingAs($user)
        ->get(route('invitations.render', $invitationMidEvent))
        ->assertOk()
        ->assertSee('data-countdown-status="upcoming"', false)
        ->assertSee('Menuju Resepsi Akhir Pekan');

    // Case 3: All active events have passed -> shows 'Acara telah selesai'
    $invitationPast = Invitation::factory()->create([
        'user_id' => $user->id,
        'template_id' => $template->id,
    ]);

    Event::factory()->akad()->past(3)->create(['invitation_id' => $invitationPast->id]);
    Event::factory()->resepsi()->past(2)->create(['invitation_id' => $invitationPast->id]);

    $this->actingAs($user)
        ->get(route('invitations.render', $invitationPast))
        ->assertOk()
        ->assertSee('data-countdown-status="finished"', false)
        ->assertSee('Acara telah selesai');
});

test('non-owner users are forbidden from updating invitation events', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $owner = createEventTestUser('free');
    $stranger = createEventTestUser('free');
    $invitation = Invitation::factory()->create(['user_id' => $owner->id]);

    Volt::actingAs($stranger)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->assertForbidden();
});
