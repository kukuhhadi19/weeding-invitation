<?php

use App\Models\Invitation;
use App\Models\SubscriptionTier;
use App\Models\Template;
use App\Models\User;
use App\Services\InvitationDraftService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SubscriptionTierSeeder;
use Database\Seeders\TemplateSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Schema;
use Livewire\Volt\Volt;

function createInvitationTestUser(string $tierSlug = 'free'): User
{
    $tier = SubscriptionTier::where('slug', $tierSlug)->first();

    return User::factory()->create([
        'role' => 'user',
        'subscription_tier_id' => $tier?->id,
        'email_verified_at' => now(),
    ]);
}

test('invitations migration defines required columns and routes require verified auth', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    expect(Schema::hasColumns('invitations', [
        'id',
        'user_id',
        'template_id',
        'slug',
        'status',
        'groom_name',
        'bride_name',
        'last_autosaved_at',
    ]))->toBeTrue();

    $invitation = Invitation::factory()->create();

    $this->get(route('invitations.index'))->assertRedirect(route('login'));
    $this->get(route('invitations.create'))->assertRedirect(route('login'));
    $this->get(route('invitations.edit', $invitation))->assertRedirect(route('login'));
    $this->get(route('invitations.render', $invitation))->assertRedirect(route('login'));

    $unverified = User::factory()->unverified()->create();
    $this->actingAs($unverified)
        ->get(route('invitations.index'))
        ->assertRedirect(route('verification.notice'));
});

test('user can create persisted draft from wizard and auto redirects to split-screen editor', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $freeUser = createInvitationTestUser('free');
    $freeTemplate = Template::where('slug', 'classic-floral-ivory')->firstOrFail();

    Volt::actingAs($freeUser)
        ->withQueryParams(['template' => $freeTemplate->slug])
        ->test('pages.invitations.create')
        ->set('groom_name', '')
        ->call('saveNewDraft')
        ->assertHasErrors(['groom_name'])
        ->set('groom_name', 'Dimas Aditya, S.T.')
        ->set('groom_nickname', 'Dimas')
        ->set('groom_parents', 'Putra Bpk. Surya & Ibu Ratna')
        ->set('bride_name', 'Nadia Kusuma, S.E.')
        ->set('bride_nickname', 'Nadia')
        ->set('bride_parents', 'Putri Bpk. Bambang & Ibu Wulan')
        ->set('couple_story_intro', 'Semoga Allah memberkahi langkah kami menuju sakinah mawaddah warahmah.')
        ->call('saveNewDraft')
        ->assertHasNoErrors();

    $draft = Invitation::where('user_id', $freeUser->id)->first();

    expect($draft)->not->toBeNull()
        ->and($draft->template_id)->toBe($freeTemplate->id)
        ->and($draft->status)->toBe(Invitation::STATUS_DRAFT)
        ->and($draft->groom_name)->toBe('Dimas Aditya, S.T.')
        ->and($draft->bride_name)->toBe('Nadia Kusuma, S.E.')
        ->and($draft->slug)->not->toBeEmpty()
        ->and($draft->last_autosaved_at)->not->toBeNull();
});

test('tier quota and premium template lock are enforced across wizard and draft service', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $freeUser = createInvitationTestUser('free');
    $basicUser = createInvitationTestUser('basic');

    $freeTemplate = Template::where('slug', 'classic-floral-ivory')->firstOrFail();
    $premiumTemplate = Template::where('slug', 'kirana-adat-nusantara')->firstOrFail();
    $draftService = app(InvitationDraftService::class);

    // Free user cannot use premium template at service level
    expect(fn () => $draftService->createDraft($freeUser, $premiumTemplate, [
        'groom_name' => 'Raka Pratama',
        'bride_name' => 'Dina Lestari',
    ]))->toThrow(AuthorizationException::class);

    // Free user reaches limit (1 / 1) after first active draft
    $firstDraft = $draftService->createDraft($freeUser, $freeTemplate, [
        'groom_name' => 'Raka Pertama',
        'bride_name' => 'Dina Pertama',
    ]);

    expect($firstDraft)->not->toBeNull();

    // Second draft blocked on wizard screen & service
    $this->actingAs($freeUser)
        ->get(route('invitations.create', ['template' => $freeTemplate->slug]))
        ->assertOk()
        ->assertSee('Kuota Undangan Penuh')
        ->assertSee(route('subscription.index'));

    expect(fn () => $draftService->createDraft($freeUser, $freeTemplate, [
        'groom_name' => 'Raka Kedua',
        'bride_name' => 'Dina Kedua',
    ]))->toThrow(AuthorizationException::class);

    // Archived invitation frees quota slot
    $firstDraft->update(['status' => Invitation::STATUS_ARCHIVED]);
    $secondDraft = $draftService->createDraft($freeUser, $freeTemplate, [
        'groom_name' => 'Raka Baru',
        'bride_name' => 'Dina Baru',
    ]);
    expect($secondDraft)->not->toBeNull();

    // Paid tier (Basic: limit 3, premium unlocked) can create multiple including premium templates
    $basicPremiumDraft = $draftService->createDraft($basicUser, $premiumTemplate, [
        'groom_name' => 'Bagas Wijaya',
        'bride_name' => 'Larasati Dewi',
    ]);
    expect($basicPremiumDraft->template_id)->toBe($premiumTemplate->id);
});

test('custom slug respects subscription custom_slug permission and rejects reserved system routes', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $freeUser = createInvitationTestUser('free');
    $premiumUser = createInvitationTestUser('premium');
    $freeTemplate = Template::where('slug', 'classic-floral-ivory')->firstOrFail();
    $draftService = app(InvitationDraftService::class);

    // Free tier cannot choose custom slug; ignores input slug cleanly
    $freeDraft = $draftService->createDraft($freeUser, $freeTemplate, [
        'groom_name' => 'Raka Pratama',
        'bride_name' => 'Dina Lestari',
        'slug' => 'slug-kustom-coba',
    ]);
    expect($freeDraft->slug)->not->toBe('slug-kustom-coba');

    // Premium tier rejects reserved route slugs
    Volt::actingAs($premiumUser)
        ->withQueryParams(['template' => $freeTemplate->slug])
        ->test('pages.invitations.create')
        ->set('groom_name', 'Raka Pratama')
        ->set('bride_name', 'Dina Lestari')
        ->set('slug', 'admin')
        ->call('saveNewDraft')
        ->assertHasErrors(['slug'])
        ->set('slug', 'dashboard')
        ->call('saveNewDraft')
        ->assertHasErrors(['slug'])
        ->set('slug', 'raka-dina-oktober')
        ->call('saveNewDraft')
        ->assertHasNoErrors();

    expect(Invitation::where('slug', 'raka-dina-oktober')->where('user_id', $premiumUser->id)->exists())->toBeTrue();
});

test('editor enforces strictly locked theming, injects css custom properties, and prevents cross-user access', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $owner = createInvitationTestUser('premium');
    $stranger = createInvitationTestUser('premium');
    $template = Template::where('slug', 'kirana-adat-nusantara')->firstOrFail();

    $invitation = Invitation::factory()->create([
        'user_id' => $owner->id,
        'template_id' => $template->id,
        'groom_name' => 'Prabowo Kusuma',
        'bride_name' => 'Sekar Arum',
        'couple_story_intro' => 'Bersatu dalam ikatan suci.',
    ]);

    // Editor renders without color pickers or font override dropdowns
    $this->actingAs($owner)
        ->get(route('invitations.edit', $invitation))
        ->assertOk()
        ->assertSee('Tema Terkunci')
        ->assertSee($template->name)
        ->assertDontSee('type="color"', false)
        ->assertDontSee('name="themeConfig', false)
        ->assertDontSee('fontHeading', false);

    // Render endpoint emits CSS custom properties (--color-primary, --font-heading, --inv-primary) & couple data
    $primaryHex = $template->theme_config['primaryColor'];
    $secondaryHex = $template->theme_config['secondaryColor'];

    $this->actingAs($owner)
        ->get(route('invitations.render', $invitation))
        ->assertOk()
        ->assertSee("--color-primary: {$primaryHex};", false)
        ->assertSee("--color-secondary: {$secondaryHex};", false)
        ->assertSee("--inv-primary: {$primaryHex};", false)
        ->assertSee('--font-heading:', false)
        ->assertSee('Prabowo Kusuma')
        ->assertSee('Sekar Arum');

    // Attempted theme/template injection via service payload leaves template config strictly locked
    app(InvitationDraftService::class)->updateDraft($invitation, $owner, [
        'groom_name' => 'Prabowo Kusuma',
        'bride_name' => 'Sekar Arum',
        'primaryColor' => '#FF0000',
        'theme_config' => ['primaryColor' => '#00FF00'],
        'template_id' => 9999,
    ]);

    $invitation->refresh();
    expect($invitation->template_id)->toBe($template->id)
        ->and($invitation->resolvedThemeConfig()['primaryColor'])->toBe($primaryHex);

    // Other users cannot view or edit the draft
    $this->actingAs($stranger)
        ->get(route('invitations.edit', $invitation))
        ->assertForbidden();

    $this->actingAs($stranger)
        ->get(route('invitations.render', $invitation))
        ->assertForbidden();
});

test('editor polls every 30 seconds and autosaves dirty draft changes accurately', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $user = createInvitationTestUser('free');
    $template = Template::where('slug', 'classic-floral-ivory')->firstOrFail();

    $initialSavedAt = now()->subMinutes(5)->startOfSecond();
    $invitation = Invitation::factory()->create([
        'user_id' => $user->id,
        'template_id' => $template->id,
        'groom_name' => 'Arif Budiman',
        'bride_name' => 'Maya Sari',
        'last_autosaved_at' => $initialSavedAt,
    ]);

    $this->actingAs($user)
        ->get(route('invitations.edit', $invitation))
        ->assertOk()
        ->assertSeeHtml('wire:poll.30s="autoSaveDraft"');

    // Calling autoSaveDraft without dirty changes skips unnecessary DB write
    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->assertSet('hasUnsavedChanges', false)
        ->call('autoSaveDraft')
        ->assertSet('previewRevision', 1);

    $invitation->refresh();
    expect($invitation->last_autosaved_at->equalTo($initialSavedAt))->toBeTrue();

    // Modifying couple field marks dirty; autoSaveDraft persists new data & updates last_autosaved_at
    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->set('groom_name', 'Arif Budiman, M.Sc')
        ->set('bride_nickname', 'Maya')
        ->assertSet('hasUnsavedChanges', true)
        ->call('autoSaveDraft')
        ->assertHasNoErrors()
        ->assertSet('hasUnsavedChanges', false)
        ->assertSet('previewRevision', 2)
        ->assertSee('Draft tersimpan otomatis pukul');

    $invitation->refresh();
    expect($invitation->groom_name)->toBe('Arif Budiman, M.Sc')
        ->and($invitation->bride_nickname)->toBe('Maya')
        ->and($invitation->last_autosaved_at->gt($initialSavedAt))->toBeTrue();
});

test('my invitations page lists user drafts with delete support and links cleanly in sidebar', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $user = createInvitationTestUser('free');
    $otherUser = createInvitationTestUser('free');
    $template = Template::where('slug', 'classic-floral-ivory')->firstOrFail();

    $ownDraft = Invitation::factory()->create([
        'user_id' => $user->id,
        'template_id' => $template->id,
        'groom_name' => 'Hendra Putra',
        'groom_nickname' => 'Hendra',
        'bride_name' => 'Sinta Dewi',
        'bride_nickname' => 'Sinta',
    ]);

    $otherDraft = Invitation::factory()->create([
        'user_id' => $otherUser->id,
        'template_id' => $template->id,
        'groom_name' => 'Orang Lain Pria',
        'bride_name' => 'Orang Lain Wanita',
    ]);

    $this->actingAs($user)
        ->get(route('invitations.index'))
        ->assertOk()
        ->assertSee('Undangan Saya')
        ->assertSee('Sinta &amp; Hendra', false)
        ->assertSee('1/1 Undangan Aktif')
        ->assertDontSee('Orang Lain Pria');

    // Cannot delete another user's draft
    Volt::actingAs($user)
        ->test('pages.invitations.index')
        ->call('confirmDelete', $otherDraft->id)
        ->assertForbidden();

    // Owner deletes own draft cleanly
    Volt::actingAs($user)
        ->test('pages.invitations.index')
        ->call('confirmDelete', $ownDraft->id)
        ->call('deleteInvitation')
        ->assertSee('berhasil dihapus');

    expect(Invitation::find($ownDraft->id))->toBeNull();
});
