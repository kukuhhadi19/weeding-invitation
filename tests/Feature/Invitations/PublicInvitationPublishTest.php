<?php

use App\Models\Event;
use App\Models\GalleryPhoto;
use App\Models\Invitation;
use App\Models\LoveStory;
use App\Models\SubscriptionTier;
use App\Models\Template;
use App\Models\User;
use App\Services\InvitationDraftService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SubscriptionTierSeeder;
use Database\Seeders\TemplateSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

function createPublicInviteUser(string $tierSlug = 'free'): User
{
    $tier = SubscriptionTier::where('slug', $tierSlug)->first();

    return User::factory()->create([
        'role' => 'user',
        'subscription_tier_id' => $tier?->id,
        'email_verified_at' => now(),
    ]);
}

test('reserved system routes are never shadowed by public invitation wildcard route', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $this->get('/login')->assertOk();
    $this->get('/register')->assertOk();
    $this->get('/dashboard')->assertRedirect('/login');
    $this->get('/templates')->assertRedirect('/login');
    $this->get('/invitations')->assertRedirect('/login');
    $this->get('/subscription')->assertRedirect('/login');
    $this->get('/admin/dashboard')->assertRedirect('/login');

    // Even if a database row somehow held a reserved slug, route regex blocks /{slug} from matching it
    $draftRow = Invitation::factory()->published()->create(['slug' => 'admin']);
    expect($draftRow->slug)->toBe('admin');
    $this->get('/admin')->assertNotFound();
});

test('public invitation slug page returns 404 for drafts and toggles cleanly via dashboard, list, and editor publish buttons', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $owner = createPublicInviteUser('free');
    $stranger = createPublicInviteUser('free');
    $template = Template::where('slug', 'classic-floral-ivory')->firstOrFail();

    $invitation = Invitation::factory()->create([
        'user_id' => $owner->id,
        'template_id' => $template->id,
        'slug' => 'raka-dina-2026',
        'groom_name' => 'Raka Pratama',
        'bride_name' => 'Dina Lestari',
        'status' => Invitation::STATUS_DRAFT,
    ]);

    // Draft slug returns 404 publicly
    $this->get(route('invitations.public', ['slug' => $invitation->slug]))
        ->assertNotFound();

    // Non-owner cannot publish via dashboard or invitations index
    Volt::actingAs($stranger)
        ->test('components.dashboard-invitations-panel')
        ->call('publish', $invitation->id)
        ->assertForbidden();

    // Dashboard shows draft + Publish CTA; clicking Publish activates /{slug}
    $this->actingAs($owner)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Undangan Saya &amp; Status Publikasi', false)
        ->assertSee('Publish');

    Volt::actingAs($owner)
        ->test('components.dashboard-invitations-panel')
        ->call('publish', $invitation->id)
        ->assertSee('berhasil dipublikasikan');

    $invitation->refresh();
    expect($invitation->status)->toBe(Invitation::STATUS_PUBLISHED)
        ->and($invitation->published_at)->not->toBeNull();

    $this->get(route('invitations.public', ['slug' => $invitation->slug]))
        ->assertOk()
        ->assertSee('Raka Pratama')
        ->assertSee('Dina Lestari');

    // Unpublish via Undangan Saya page restores 404 publicly while private render keeps working
    Volt::actingAs($owner)
        ->test('pages.invitations.index')
        ->call('unpublish', $invitation->id)
        ->assertSee('ditarik ke Draft');

    expect($invitation->fresh()->status)->toBe(Invitation::STATUS_DRAFT);

    $this->get(route('invitations.public', ['slug' => $invitation->slug]))
        ->assertNotFound();

    $this->actingAs($owner)
        ->get(route('invitations.render', $invitation))
        ->assertOk();

    // Publish again from split-screen editor header
    Volt::actingAs($owner)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->call('togglePublication')
        ->assertSee('berhasil dipublikasikan');

    expect($invitation->fresh()->status)->toBe(Invitation::STATUS_PUBLISHED);
});

test('custom slug checks uniqueness, suggests alternatives on collision, and preserves auto fallback for non-custom tiers', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $premiumUser = createPublicInviteUser('premium');
    $freeUser = createPublicInviteUser('free');
    $template = Template::where('slug', 'classic-floral-ivory')->firstOrFail();

    Invitation::factory()->create([
        'user_id' => $premiumUser->id,
        'template_id' => $template->id,
        'slug' => 'bagas-laras',
    ]);

    $draftService = app(InvitationDraftService::class);
    expect($draftService->suggestAlternativeSlug('bagas-laras'))->toBe('bagas-laras-2');

    Invitation::factory()->create([
        'user_id' => $premiumUser->id,
        'template_id' => $template->id,
        'slug' => 'bagas-laras-2',
    ]);

    expect($draftService->suggestAlternativeSlug('bagas-laras'))->toBe('bagas-laras-3');

    $premiumOwnDraft = Invitation::factory()->create([
        'user_id' => $premiumUser->id,
        'template_id' => $template->id,
        'slug' => 'draft-awal',
    ]);

    Volt::actingAs($premiumUser)
        ->test('pages.invitations.edit', ['invitation' => $premiumOwnDraft])
        ->set('slug', 'bagas-laras')
        ->call('saveDraft')
        ->assertHasErrors(['slug'])
        ->assertSee('Alternatif tersedia: bagas-laras-3');

    // Non-custom slug user keeps safe fallback URL slug even if tampering with payload
    $freeDraft = $draftService->createDraft($freeUser, $template, [
        'groom_name' => 'Andi Pratama',
        'bride_name' => 'Sari Wulandari',
        'slug' => 'custom-ilegal',
    ]);

    expect($freeDraft->slug)->not->toBe('custom-ilegal')
        ->and($freeDraft->slug)->toStartWith('andi-pratama-sari-wulandari-');
});

test('public invitation injects locked theme variables, responsive containers, full sections, lazy gallery, and watermark rules', function () {
    Storage::fake('public');
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $freeOwner = createPublicInviteUser('free');
    $basicOwner = createPublicInviteUser('basic');
    $template = Template::where('slug', 'classic-floral-ivory')->firstOrFail();

    $freeInvitation = Invitation::factory()->published()->create([
        'user_id' => $freeOwner->id,
        'template_id' => $template->id,
        'slug' => 'free-wedding-demo',
        'groom_name' => 'Budi Santoso',
        'bride_name' => 'Ani Wijaya',
        'couple_story_intro' => 'Kasih yang abadi.',
        'gift_info' => [
            ['type' => 'bank', 'provider' => 'Bank BCA', 'account_number' => '1112223334', 'account_name' => 'Ani Wijaya'],
        ],
    ]);

    Event::factory()->akad()->create([
        'invitation_id' => $freeInvitation->id,
        'title' => 'Akad Nikah Suci',
        'venue_name' => 'Masjid Istiqlal',
        'event_date' => now()->addDays(15)->toDateString(),
    ]);
    LoveStory::factory()->create([
        'invitation_id' => $freeInvitation->id,
        'title' => 'Kisah Pertama Kami',
    ]);
    Storage::disk('public')->put('invitations/demo/photo.webp', 'webp');
    GalleryPhoto::factory()->create([
        'invitation_id' => $freeInvitation->id,
        'photo_path' => 'invitations/demo/photo.webp',
        'caption' => 'Sesi Pre-Wedding',
    ]);

    $primaryHex = $template->theme_config['primaryColor'];

    $this->get('/free-wedding-demo?to=Bapak+Surya')
        ->assertOk()
        ->assertSee('Kepada Yth. Bapak Surya')
        ->assertSee("--color-primary: {$primaryHex};", false)
        ->assertSee("--inv-primary: {$primaryHex};", false)
        ->assertSee('md:max-w-2xl lg:max-w-5xl', false)
        ->assertSee('Akad Nikah Suci')
        ->assertSee('Masjid Istiqlal')
        ->assertSee('Menuju Akad Nikah Suci')
        ->assertSee('Kisah Pertama Kami')
        ->assertSee('loading="lazy"', false)
        ->assertSee('decoding="async"', false)
        ->assertSee('Sesi Pre-Wedding')
        ->assertSee('Salin Nomor Rekening')
        ->assertSee('Dibuat dengan NikahDigital')
        ->assertDontSee('Nadia Putri');

    // Paid user (Basic) invitation hides platform watermark
    $basicInvitation = Invitation::factory()->published()->create([
        'user_id' => $basicOwner->id,
        'template_id' => $template->id,
        'slug' => 'paid-wedding-demo',
    ]);

    $this->get('/paid-wedding-demo')
        ->assertOk()
        ->assertDontSee('Dibuat dengan NikahDigital');

    // Preview stages expose Desktop 1440px, Tablet 768px, and Mobile 375px toggles
    Volt::actingAs($freeOwner)
        ->test('pages.invitations.edit', ['invitation' => $freeInvitation])
        ->set('previewViewport', 'tablet')
        ->assertSee('w-[768px]');
});

test('background music player renders muted autoplay with toggle button when enabled and validates external audio urls', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $user = createPublicInviteUser('free');
    $template = Template::where('slug', 'classic-floral-ivory')->firstOrFail();

    $invitation = Invitation::factory()->published()->create([
        'user_id' => $user->id,
        'template_id' => $template->id,
        'slug' => 'music-test-slug',
        'music_enabled' => false,
        'music_url' => null,
    ]);

    // Disabled -> no audio player rendered
    $this->get('/music-test-slug')
        ->assertOk()
        ->assertDontSee('data-music-player', false);

    // Rejects insecure http:// external link
    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->set('music_enabled', true)
        ->set('music_url', 'http://insecure.example.com/song.mp3')
        ->call('saveDraft')
        ->assertHasErrors(['music_url'])
        ->set('music_url', 'audio/romantic-piano.wav')
        ->call('saveDraft')
        ->assertHasNoErrors();

    expect($invitation->fresh()->music_enabled)->toBeTrue()
        ->and($invitation->fresh()->music_url)->toBe('audio/romantic-piano.wav');

    $this->get('/music-test-slug')
        ->assertOk()
        ->assertSee('data-music-player', false)
        ->assertSee('autoplay', false)
        ->assertSee('muted', false)
        ->assertSee('data-music-toggle', false)
        ->assertSee('Putar Musik')
        ->assertSee('audio/romantic-piano.wav', false);
});
