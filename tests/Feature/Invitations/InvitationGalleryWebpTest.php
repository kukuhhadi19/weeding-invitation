<?php

use App\Models\GalleryPhoto;
use App\Models\Invitation;
use App\Models\SubscriptionTier;
use App\Models\Template;
use App\Models\User;
use App\Services\GalleryPhotoService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SubscriptionTierSeeder;
use Database\Seeders\TemplateSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

function createGalleryTestUser(string $tierSlug = 'free'): User
{
    $tier = SubscriptionTier::where('slug', $tierSlug)->first();

    return User::factory()->create([
        'role' => 'user',
        'subscription_tier_id' => $tier?->id,
        'email_verified_at' => now(),
    ]);
}

test('gallery_photos migration defines required columns and cascades storage cleanup when invitation is deleted', function () {
    Storage::fake('public');
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    expect(Schema::hasColumns('gallery_photos', [
        'id',
        'invitation_id',
        'photo_path',
        'caption',
        'sort_order',
    ]))->toBeTrue();

    $user = createGalleryTestUser('free');
    $invitation = Invitation::factory()->create(['user_id' => $user->id]);

    $path = "invitations/{$invitation->id}/gallery/sample.webp";
    Storage::disk('public')->put($path, 'fake-webp-bytes');
    GalleryPhoto::factory()->create([
        'invitation_id' => $invitation->id,
        'photo_path' => $path,
    ]);

    Storage::disk('public')->assertExists($path);

    $invitation->delete();

    Storage::disk('public')->assertMissing($path);
    expect(GalleryPhoto::where('invitation_id', $invitation->id)->count())->toBe(0);
});

test('user can upload multiple jpeg and png photos compressed to webp under 1mb and rendered lazily', function () {
    Storage::fake('public');
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $user = createGalleryTestUser('free');
    $template = Template::where('slug', 'classic-floral-ivory')->firstOrFail();
    $invitation = Invitation::factory()->create([
        'user_id' => $user->id,
        'template_id' => $template->id,
    ]);

    $jpegUpload = UploadedFile::fake()->image('prewed-1.jpg', 2400, 1600);
    $pngUpload = UploadedFile::fake()->image('prewed-2.png', 1600, 2200);

    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->call('setSection', 'gallery')
        ->assertSee('Galeri Foto Pre-Wedding')
        ->assertSee('0 / 5 Foto')
        ->set('photoUploads', [$jpegUpload, $pngUpload])
        ->assertHasNoErrors()
        ->assertSee('2 foto berhasil dioptimasi ke WebP');

    $photos = $invitation->galleryPhotos()->ordered()->get();
    expect($photos)->toHaveCount(2);

    foreach ($photos as $index => $photo) {
        expect($photo->photo_path)->toEndWith('.webp')
            ->and($photo->sort_order)->toBe($index);

        Storage::disk('public')->assertExists($photo->photo_path);

        $binary = Storage::disk('public')->get($photo->photo_path);
        $info = getimagesizefromstring($binary);

        expect(strlen($binary))->toBeLessThanOrEqual(GalleryPhotoService::MAX_OPTIMIZED_BYTES)
            ->and($info)->not->toBeFalse()
            ->and($info[2])->toBe(IMAGETYPE_WEBP)
            ->and(max($info[0], $info[1]))->toBeLessThanOrEqual(GalleryPhotoService::MAX_DIMENSION);
    }

    $this->actingAs($user)
        ->get(route('invitations.render', $invitation))
        ->assertOk()
        ->assertSee('Galeri Foto')
        ->assertSee('loading="lazy"', false)
        ->assertSee($photos[0]->url(), false)
        ->assertSee($photos[1]->url(), false);
});

test('gallery upload rejects unsupported mime types and files exceeding 5mb', function () {
    Storage::fake('public');
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $user = createGalleryTestUser('free');
    $invitation = Invitation::factory()->create(['user_id' => $user->id]);

    $pdfFile = UploadedFile::fake()->create('document.pdf', 120, 'application/pdf');
    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->call('setSection', 'gallery')
        ->set('photoUploads', [$pdfFile])
        ->assertHasErrors(['photoUploads.0']);

    $oversized = UploadedFile::fake()->image('huge.jpg', 1200, 1200)->size(5500);
    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->call('setSection', 'gallery')
        ->set('photoUploads', [$oversized])
        ->assertHasErrors(['photoUploads.0']);

    expect($invitation->galleryPhotos()->count())->toBe(0);
});

test('gallery enforces tier photo quota limits across free, basic, and enterprise tiers', function () {
    Storage::fake('public');
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $freeUser = createGalleryTestUser('free');
    $basicUser = createGalleryTestUser('basic');
    $enterpriseUser = createGalleryTestUser('enterprise');

    $freeInvitation = Invitation::factory()->create(['user_id' => $freeUser->id]);
    $basicInvitation = Invitation::factory()->create(['user_id' => $basicUser->id]);
    $enterpriseInvitation = Invitation::factory()->create(['user_id' => $enterpriseUser->id]);

    // Pre-fill 4 photos on Free (limit 5)
    GalleryPhoto::factory()->count(4)->sequence(
        ['sort_order' => 0],
        ['sort_order' => 1],
        ['sort_order' => 2],
        ['sort_order' => 3],
    )->create(['invitation_id' => $freeInvitation->id]);

    // Attempting to upload 2 photos (total 6 > 5) is blocked
    Volt::actingAs($freeUser)
        ->test('pages.invitations.edit', ['invitation' => $freeInvitation])
        ->call('setSection', 'gallery')
        ->set('photoUploads', [
            UploadedFile::fake()->image('a.jpg', 400, 400),
            UploadedFile::fake()->image('b.jpg', 400, 400),
        ])
        ->assertHasErrors(['photoUploads']);

    // Uploading 1 photo fills the 5/5 quota cleanly
    Volt::actingAs($freeUser)
        ->test('pages.invitations.edit', ['invitation' => $freeInvitation])
        ->call('setSection', 'gallery')
        ->set('photoUploads', [UploadedFile::fake()->image('fifth.jpg', 400, 400)])
        ->assertHasNoErrors()
        ->assertSee('5 / 5 Foto')
        ->assertSee('Kuota Galeri Foto Sudah Penuh');

    // Basic tier (limit 15) allows uploading beyond 5 photos
    GalleryPhoto::factory()->count(5)->create(['invitation_id' => $basicInvitation->id]);
    Volt::actingAs($basicUser)
        ->test('pages.invitations.edit', ['invitation' => $basicInvitation])
        ->call('setSection', 'gallery')
        ->set('photoUploads', [UploadedFile::fake()->image('sixth.jpg', 400, 400)])
        ->assertHasNoErrors()
        ->assertSee('6 / 15 Foto');

    // Enterprise unlimited quota summary
    $enterpriseQuota = app(GalleryPhotoService::class)->quotaSummary($enterpriseUser, $enterpriseInvitation);
    expect($enterpriseQuota['is_unlimited'])->toBeTrue()
        ->and($enterpriseQuota['limit_reached'])->toBeFalse();
});

test('user can reorder gallery photos via drag-drop payload or arrows, edit caption, and delete with storage cleanup', function () {
    Storage::fake('public');
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $user = createGalleryTestUser('free');
    $stranger = createGalleryTestUser('free');
    $template = Template::where('slug', 'classic-floral-ivory')->firstOrFail();
    $invitation = Invitation::factory()->create([
        'user_id' => $user->id,
        'template_id' => $template->id,
    ]);

    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->call('setSection', 'gallery')
        ->set('photoUploads', [
            UploadedFile::fake()->image('first.jpg', 300, 300),
            UploadedFile::fake()->image('second.jpg', 300, 300),
            UploadedFile::fake()->image('third.jpg', 300, 300),
        ])
        ->assertHasNoErrors();

    [$p1, $p2, $p3] = $invitation->galleryPhotos()->ordered()->get()->all();

    // Update captions & reorder via drag-drop ID sequence
    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->call('updatePhotoCaption', $p3->id, 'Momen Spesial Ketiga')
        ->call('reorderGalleryPhotos', [$p3->id, $p1->id, $p2->id])
        ->assertHasNoErrors();

    $reordered = $invitation->galleryPhotos()->ordered()->pluck('id')->all();
    expect($reordered)->toBe([$p3->id, $p1->id, $p2->id]);

    // Move arrow action swaps adjacent items
    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->call('moveGalleryPhotoDown', $p3->id);

    expect($invitation->galleryPhotos()->ordered()->pluck('id')->all())
        ->toBe([$p1->id, $p3->id, $p2->id]);

    $this->actingAs($user)
        ->get(route('invitations.render', $invitation))
        ->assertOk()
        ->assertSee('Momen Spesial Ketiga')
        ->assertSeeInOrder([$p1->url(), $p3->url(), $p2->url()]);

    // Deleting photo removes storage object and resequences remaining photos
    $deletedPath = $p3->photo_path;
    Storage::disk('public')->assertExists($deletedPath);

    Volt::actingAs($user)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->call('deleteGalleryPhoto', $p3->id)
        ->assertSee('Foto galeri berhasil dihapus');

    Storage::disk('public')->assertMissing($deletedPath);
    expect($invitation->galleryPhotos()->ordered()->pluck('sort_order')->all())->toBe([0, 1]);

    // Non-owner forbidden
    Volt::actingAs($stranger)
        ->test('pages.invitations.edit', ['invitation' => $invitation])
        ->assertForbidden();
});
