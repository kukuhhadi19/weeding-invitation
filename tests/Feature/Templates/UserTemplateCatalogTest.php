<?php

use App\Models\Category;
use App\Models\Invitation;
use App\Models\SubscriptionTier;
use App\Models\Template;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SubscriptionTierSeeder;
use Database\Seeders\TemplateSeeder;
use Livewire\Volt\Volt;

function createVerifiedCatalogUser(string $tierSlug = 'free'): User
{
    $tier = SubscriptionTier::where('slug', $tierSlug)->first();

    return User::factory()->create([
        'role' => 'user',
        'subscription_tier_id' => $tier?->id,
        'email_verified_at' => now(),
    ]);
}

test('guests and unverified users cannot access template catalog, preview, or invitation create starter', function () {
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $template = Template::active()->firstOrFail();

    $this->get(route('templates.index'))->assertRedirect(route('login'));
    $this->get(route('templates.preview', $template))->assertRedirect(route('login'));
    $this->get(route('templates.render', $template))->assertRedirect(route('login'));
    $this->get(route('invitations.create', ['template' => $template->slug]))->assertRedirect(route('login'));

    $unverifiedUser = User::factory()->unverified()->create();

    $this->actingAs($unverifiedUser)
        ->get(route('templates.index'))
        ->assertRedirect(route('verification.notice'));
});

test('catalog page shows only active templates of active categories with gratis and premium badges', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $user = createVerifiedCatalogUser('free');
    $freeTemplate = Template::where('slug', 'classic-floral-ivory')->firstOrFail();
    $premiumTemplate = Template::where('slug', 'kirana-adat-nusantara')->firstOrFail();

    $inactiveTemplate = Template::create([
        'category_id' => $freeTemplate->category_id,
        'name' => 'Draft Tersembunyi',
        'slug' => 'draft-tersembunyi',
        'template_key' => 'draft-tersembunyi',
        'blade_path' => $freeTemplate->blade_path,
        'is_premium' => false,
        'is_active' => false,
        'theme_config' => $freeTemplate->theme_config,
    ]);

    $inactiveCategory = Category::create([
        'name' => 'Kategori Nonaktif',
        'slug' => 'kategori-nonaktif',
        'is_active' => false,
        'sort_order' => 99,
    ]);

    $hiddenByCategory = Template::create([
        'category_id' => $inactiveCategory->id,
        'name' => 'Template Kategori Nonaktif',
        'slug' => 'template-kategori-nonaktif',
        'template_key' => 'template-kategori-nonaktif',
        'blade_path' => $freeTemplate->blade_path,
        'is_premium' => false,
        'is_active' => true,
        'theme_config' => $freeTemplate->theme_config,
    ]);

    $this->actingAs($user)
        ->get(route('templates.index'))
        ->assertOk()
        ->assertSee('Katalog Template')
        ->assertSee($freeTemplate->name)
        ->assertSee($premiumTemplate->name)
        ->assertSee('Gratis')
        ->assertSee('Premium')
        ->assertDontSee($inactiveTemplate->name)
        ->assertDontSee($hiddenByCategory->name);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('templates.index'))
        ->assertSee('Lihat Semua Katalog');
});

test('user can filter template catalog by category, tier tag, and search query', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $user = createVerifiedCatalogUser('free');
    $adatCategory = Category::whereHas('templates', fn ($q) => $q->where('slug', 'kirana-adat-nusantara'))->firstOrFail();

    Volt::actingAs($user)
        ->test('pages.templates.index')
        ->call('setTier', 'free')
        ->assertSee('Classic Floral Ivory')
        ->assertDontSee('Kirana Adat Nusantara')
        ->call('setTier', 'premium')
        ->assertSee('Kirana Adat Nusantara')
        ->assertDontSee('Classic Floral Ivory')
        ->call('setTier', 'all')
        ->call('setCategory', $adatCategory->slug)
        ->assertSee('Kirana Adat Nusantara')
        ->assertDontSee('Modern Minimalist Nordic')
        ->call('setCategory', 'all')
        ->set('search', 'Nordic')
        ->assertSee('Modern Minimalist Nordic')
        ->assertDontSee('Classic Floral Ivory')
        ->set('search', 'tidak-mungkin-ada-123')
        ->assertSee('Template Tidak Ditemukan')
        ->call('resetFilters')
        ->assertSee('Classic Floral Ivory')
        ->assertSee('Kirana Adat Nusantara');
});

test('catalog modal and standalone preview support desktop 1440px and mobile 375px viewports and locked render', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $user = createVerifiedCatalogUser('free');
    $template = Template::where('slug', 'classic-floral-ivory')->firstOrFail();

    // Modal preview toggle 1440px <-> 375px
    Volt::actingAs($user)
        ->test('pages.templates.index')
        ->call('openPreview', $template->id)
        ->assertSet('showPreviewModal', true)
        ->assertSet('previewViewport', 'desktop')
        ->assertSee('w-[1440px]')
        ->assertSee(route('templates.render', $template))
        ->set('previewViewport', 'mobile')
        ->assertSee('w-[375px]')
        ->call('closePreview')
        ->assertSet('showPreviewModal', false);

    // Standalone preview page
    $this->actingAs($user)
        ->get(route('templates.preview', $template))
        ->assertOk()
        ->assertSee('w-[1440px]')
        ->assertSee('1440px')
        ->assertSee('375px');

    Volt::actingAs($user)
        ->test('pages.templates.preview', ['template' => $template])
        ->assertSet('previewViewport', 'desktop')
        ->set('previewViewport', 'mobile')
        ->assertSee('w-[375px]');

    // Direct render route outputs actual invitation blade with locked theme color
    $primaryHex = $template->theme_config['primaryColor'] ?? '#8B5E3C';
    $this->actingAs($user)
        ->get(route('templates.render', $template))
        ->assertOk()
        ->assertSee($primaryHex);

    // Inactive template blocked with 404 for standard users, accessible to admin
    $template->update(['is_active' => false]);

    $this->actingAs($user)
        ->get(route('templates.preview', $template))
        ->assertNotFound();

    $this->actingAs($user)
        ->get(route('templates.render', $template))
        ->assertNotFound();

    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('templates.preview', $template))
        ->assertOk();
});

test('selecting template routes free user cleanly or gates premium templates and quota limits with upgrade modal', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $freeUser = createVerifiedCatalogUser('free');
    $basicUser = createVerifiedCatalogUser('basic');

    $freeTemplate = Template::where('slug', 'classic-floral-ivory')->firstOrFail();
    $premiumTemplate = Template::where('slug', 'kirana-adat-nusantara')->firstOrFail();

    // Free user selecting free template redirects to /invitations/create?template=...
    Volt::actingAs($freeUser)
        ->test('pages.templates.index')
        ->call('selectTemplate', $freeTemplate->id)
        ->assertRedirect(route('invitations.create', ['template' => $freeTemplate->slug]));

    // Free user selecting premium template opens upgrade modal instead of redirecting
    Volt::actingAs($freeUser)
        ->test('pages.templates.index')
        ->call('selectTemplate', $premiumTemplate->id)
        ->assertSet('showUpgradeModal', true)
        ->assertSet('upgradeReason', 'premium_required')
        ->assertSee('Template Premium Terkunci')
        ->assertSee(route('subscription.index'));

    // Same premium lock holds from standalone preview page
    Volt::actingAs($freeUser)
        ->test('pages.templates.preview', ['template' => $premiumTemplate])
        ->call('selectTemplate', $premiumTemplate->id)
        ->assertSet('showUpgradeModal', true)
        ->assertSet('upgradeReason', 'premium_required')
        ->assertSee('Template Premium Terkunci');

    // Paid tier user can select premium template cleanly
    Volt::actingAs($basicUser)
        ->test('pages.templates.index')
        ->call('selectTemplate', $premiumTemplate->id)
        ->assertRedirect(route('invitations.create', ['template' => $premiumTemplate->slug]));

    // Quota full gate for free user even on free template
    Invitation::factory()->published()->create([
        'user_id' => $freeUser->id,
        'template_id' => $freeTemplate->id,
    ]);

    Volt::actingAs($freeUser)
        ->test('pages.templates.index')
        ->call('selectTemplate', $freeTemplate->id)
        ->assertSet('showUpgradeModal', true)
        ->assertSet('upgradeReason', 'quota_reached')
        ->assertSee('Kuota Undangan Penuh');
});

test('invitation create starter renders split layout without color pickers and guards locked premium templates', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $freeUser = createVerifiedCatalogUser('free');
    $basicUser = createVerifiedCatalogUser('basic');

    $freeTemplate = Template::where('slug', 'classic-floral-ivory')->firstOrFail();
    $premiumTemplate = Template::where('slug', 'kirana-adat-nusantara')->firstOrFail();

    // Unlocked free template loads split-screen create starter without theme color pickers
    $this->actingAs($freeUser)
        ->get(route('invitations.create', ['template' => $freeTemplate->slug]))
        ->assertOk()
        ->assertSee('Buat Undangan Baru')
        ->assertSee($freeTemplate->name)
        ->assertSee('Tema Terkunci')
        ->assertSee('Live Preview')
        ->assertDontSee('type="color"', false);

    // Direct URL access to premium template by free user is blocked safely
    $this->actingAs($freeUser)
        ->get(route('invitations.create', ['template' => $premiumTemplate->slug]))
        ->assertOk()
        ->assertSee('Template Premium Terkunci')
        ->assertSee(route('subscription.index'))
        ->assertDontSee('Data Mempelai Pria');

    // Paid tier user accesses premium create starter cleanly
    $this->actingAs($basicUser)
        ->get(route('invitations.create', ['template' => $premiumTemplate->slug]))
        ->assertOk()
        ->assertSee('Buat Undangan Baru')
        ->assertSee($premiumTemplate->name)
        ->assertSee('Data Mempelai Pria');
});
