<?php

use App\Models\Invitation;
use App\Models\LoveStory;
use App\Models\SubscriptionTier;
use App\Models\Template;
use App\Models\User;
use App\Services\InvitationStoryGiftService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SubscriptionTierSeeder;
use Database\Seeders\TemplateSeeder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

function createStoryGiftTestUser(string $tierSlug = 'free'): User
{
    $tier = SubscriptionTier::where('slug', $tierSlug)->first();

    return User::factory()->create([
        'role' => 'user',
        'subscription_tier_id' => $tier?->id,
        'email_verified_at' => now(),
    ]);
}

test('love_stories migration defines required columns, casts gift_info json, and cascades on delete', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    expect(Schema::hasColumns('love_stories', [
        'id',
        'invitation_id',
        'title',
        'story_date',
        'description',
        'photo_path',
        'sort_order',
    ]))->toBeTrue();

    expect(Schema::hasColumn('invitations', 'gift_info'))->toBeTrue();

    $invitation = Invitation::factory()->create([
        'gift_info' => [
            ['type' => 'bank', 'provider' => 'Bank BCA', 'account_number' => '1122334455', 'account_name' => 'Test User'],
        ],
    ]);

    $story = LoveStory::factory()->create(['invitation_id' => $invitation->id]);

    expect($invitation->fresh()->gift_info)->toBeArray()
        ->and($invitation->fresh()->gift_info[0]['provider'])->toBe('Bank BCA');

    $invitation->delete();

    expect(LoveStory::find($story->id))->toBeNull();
});

test('user can create, reorder, save, and render love story timeline via editor', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $user = createStoryGiftTestUser('free');
    $template = Template::where('slug', 'classic-floral-ivory')->firstOrFail();
    $invitation = Invitation::factory()->create([
        'user_id' => $user->id,
        'template_id' => $template->id,
    ]);

    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->call('setSection', 'stories')
        ->assertSee('Timeline Kisah Cinta')
        ->set('loveStories.0.title', 'Lamaran Keluarga')
        ->set('loveStories.0.story_date', '2025-08-17')
        ->set('loveStories.0.description', 'Kami mengikat janji suci di hadapan kedua orang tua.')
        ->call('addLoveStory')
        ->set('loveStories.1.title', 'Pertemuan Pertama')
        ->set('loveStories.1.story_date', '2022-05-14')
        ->set('loveStories.1.description', 'Bertemu pertama kali di seminar kampus Yogyakarta.')
        ->call('moveLoveStoryUp', 1)
        ->call('saveLoveStories')
        ->assertHasNoErrors()
        ->assertSee('Timeline Kisah Cinta berhasil disimpan');

    $savedStories = $invitation->loveStories()->ordered()->get();

    expect($savedStories)->toHaveCount(2)
        ->and($savedStories[0]->title)->toBe('Pertemuan Pertama')
        ->and($savedStories[0]->sort_order)->toBe(0)
        ->and($savedStories[1]->title)->toBe('Lamaran Keluarga')
        ->and($savedStories[1]->sort_order)->toBe(1);

    $this->actingAs($user)
        ->get(route('invitations.render', $invitation))
        ->assertOk()
        ->assertSeeInOrder(['Pertemuan Pertama', 'Lamaran Keluarga'])
        ->assertSee('14 Mei 2022')
        ->assertSee('17 Agustus 2025');
});

test('love story timeline enforces minimum 1 entry, maximum 10 entries, and field validation', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $user = createStoryGiftTestUser('free');
    $invitation = Invitation::factory()->create(['user_id' => $user->id]);
    $service = app(InvitationStoryGiftService::class);

    // UI prevents deleting below 1 entry
    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->call('setSection', 'stories')
        ->call('removeLoveStory', 0)
        ->assertHasErrors(['loveStories']);

    // Service enforces min 1 & max 10
    expect(fn () => $service->syncLoveStories($invitation, []))
        ->toThrow(ValidationException::class);

    $elevenStories = collect(range(1, 11))->map(fn (int $i) => [
        'title' => "Cerita Ke-{$i}",
        'story_date' => '2024-01-01',
        'description' => 'Deskripsi cerita perjalanan kami berdua.',
    ])->all();

    expect(fn () => $service->syncLoveStories($invitation, $elevenStories))
        ->toThrow(ValidationException::class);

    $tenStories = array_slice($elevenStories, 0, 10);
    $saved = $service->syncLoveStories($invitation, $tenStories);
    expect($saved)->toHaveCount(10);

    // Editor addLoveStory caps strictly at 10
    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->call('setSection', 'stories')
        ->assertSee('10 / 10 Cerita')
        ->call('addLoveStory')
        ->assertCount('loveStories', 10);
});

test('user can save bank and e-wallet gift accounts in gift_info json and render copy account cards', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $user = createStoryGiftTestUser('free');
    $template = Template::where('slug', 'classic-floral-ivory')->firstOrFail();
    $invitation = Invitation::factory()->create([
        'user_id' => $user->id,
        'template_id' => $template->id,
    ]);

    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->call('setSection', 'gift')
        ->assertSee('Amplop / Hadiah Digital')
        ->set('giftAccounts.0.type', 'bank')
        ->set('giftAccounts.0.provider', 'Bank BCA')
        ->set('giftAccounts.0.account_number', '7788990011')
        ->set('giftAccounts.0.account_name', 'Dina Lestari')
        ->call('addGiftAccount', 'ewallet')
        ->set('giftAccounts.1.provider', 'DANA')
        ->set('giftAccounts.1.account_number', '081299887766')
        ->set('giftAccounts.1.account_name', 'Raka Pratama')
        ->call('saveGiftInfo')
        ->assertHasNoErrors()
        ->assertSee('Info Hadiah Digital berhasil disimpan');

    $invitation->refresh();

    expect($invitation->gift_info)->toHaveCount(2)
        ->and($invitation->gift_info[0]['type'])->toBe('bank')
        ->and($invitation->gift_info[0]['provider'])->toBe('Bank BCA')
        ->and($invitation->gift_info[0]['account_number'])->toBe('7788990011')
        ->and($invitation->gift_info[1]['type'])->toBe('ewallet')
        ->and($invitation->gift_info[1]['provider'])->toBe('DANA')
        ->and($invitation->gift_info[1]['account_number'])->toBe('081299887766');

    $this->actingAs($user)
        ->get(route('invitations.render', $invitation))
        ->assertOk()
        ->assertSee('Hadiah Digital')
        ->assertSee('Bank BCA')
        ->assertSee('7788990011')
        ->assertSee('a.n. Dina Lestari')
        ->assertSee('Transfer Bank')
        ->assertSee('DANA')
        ->assertSee('081299887766')
        ->assertSee('a.n. Raka Pratama')
        ->assertSee('E-Wallet')
        ->assertSee('Salin Nomor Rekening')
        ->assertSee('data-copy-account="7788990011"', false)
        ->assertSee('data-copy-account="081299887766"', false);

    // Clearing gift accounts hides digital gift section cleanly on render
    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->call('setSection', 'gift')
        ->call('removeGiftAccount', 1)
        ->call('removeGiftAccount', 0)
        ->call('saveGiftInfo')
        ->assertHasNoErrors();

    expect($invitation->fresh()->gift_info)->toBe([]);

    $this->actingAs($user)
        ->get(route('invitations.render', $invitation))
        ->assertOk()
        ->assertDontSee('Salin Nomor Rekening');
});

test('gift account validation rejects malformed account numbers and supports 30s autosave cleanly', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $user = createStoryGiftTestUser('free');
    $otherUser = createStoryGiftTestUser('free');
    $invitation = Invitation::factory()->create(['user_id' => $user->id]);

    // Invalid non-numeric account number rejected
    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->call('setSection', 'gift')
        ->set('giftAccounts.0.provider', 'Bank Mandiri')
        ->set('giftAccounts.0.account_number', 'abc-invalid')
        ->set('giftAccounts.0.account_name', 'Pemilik Akun')
        ->call('saveGiftInfo')
        ->assertHasErrors(['giftAccounts.0.account_number']);

    // Autosave persists dirty story & gift edits together
    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->set('loveStories.0.title', 'Momen Spesial Autosave')
        ->set('loveStories.0.story_date', '2024-06-10')
        ->set('loveStories.0.description', 'Cerita tersimpan otomatis saat mengedit.')
        ->set('giftAccounts.0.provider', 'Bank BRI')
        ->set('giftAccounts.0.account_number', '9988776655')
        ->set('giftAccounts.0.account_name', 'Dina & Raka')
        ->assertSet('hasUnsavedChanges', true)
        ->call('autoSaveDraft')
        ->assertHasNoErrors()
        ->assertSet('hasUnsavedChanges', false);

    $invitation->refresh();
    expect($invitation->loveStories()->first()?->title)->toBe('Momen Spesial Autosave')
        ->and($invitation->gift_info[0]['provider'])->toBe('Bank BRI');

    // Non-owner forbidden
    Volt::actingAs($otherUser)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->assertForbidden();
});
