<?php

use App\Models\Category;
use App\Models\Template;
use App\Models\User;
use App\Services\ThemeConfigService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\TemplateSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;

function createTemplateAdmin(): User
{
    return User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
    ]);
}

test('template seeder seeds four templates linked to seeded categories idempotently', function () {
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);
    $this->seed(TemplateSeeder::class);

    expect(Template::count())->toBe(4)
        ->and(Template::where('is_premium', true)->count())->toBe(2)
        ->and(Template::where('is_premium', false)->count())->toBe(2);

    $klasik = Category::where('slug', 'klasik')->first();
    expect($klasik?->templatesCount())->toBe(1);
});

test('non-admin users cannot access admin template management or preview routes', function () {
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);
    $template = Template::first();

    $this->get('/admin/templates')->assertRedirect('/login');
    $this->get(route('admin.templates.preview', $template))->assertRedirect('/login');

    $unverifiedAdmin = User::factory()->unverified()->create(['role' => 'admin']);
    $this->actingAs($unverifiedAdmin)->get('/admin/templates')->assertRedirect('/verify-email');

    $regularUser = User::factory()->create([
        'role' => 'user',
        'email_verified_at' => now(),
    ]);

    $this->actingAs($regularUser)->get('/admin/templates')->assertForbidden();
    $this->actingAs($regularUser)->get(route('admin.templates.preview', $template))->assertForbidden();
});

test('admin can view, search, and filter templates on studio page', function () {
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);
    $admin = createTemplateAdmin();

    $this->actingAs($admin)
        ->get('/admin/templates')
        ->assertOk()
        ->assertSeeVolt('pages.admin.templates')
        ->assertSee('Classic Floral Ivory')
        ->assertSee('Kirana Adat Nusantara');

    Volt::actingAs($admin)
        ->test('pages.admin.templates')
        ->call('setTier', 'premium')
        ->assertSee('Kirana Adat Nusantara')
        ->assertDontSee('Classic Floral Ivory')
        ->call('setTier', 'all')
        ->set('search', 'Nordic')
        ->assertSee('Modern Minimalist Nordic')
        ->assertDontSee('Rustic Botanical Sage');
});

test('admin can create template with thumbnail upload and locked themeConfig visual editor', function () {
    Storage::fake('public');
    $this->seed(CategorySeeder::class);

    $category = Category::where('slug', 'adat-tradisional')->first();
    $admin = createTemplateAdmin();
    $thumbnail = UploadedFile::fake()->image('royal-gold.png', 600, 400);

    $themeConfig = app(ThemeConfigService::class)->defaultConfig();
    $themeConfig['primaryColor'] = '#1D4ED8';
    $themeConfig['fontHeading'] = 'Cormorant Garamond';
    $themeConfig['buttonStyle'] = 'pill';

    Volt::actingAs($admin)
        ->test('pages.admin.templates')
        ->call('openCreateModal')
        ->set('name', 'Royal Javanese Blue')
        ->assertSet('slug', 'royal-javanese-blue')
        ->assertSet('template_key', 'royal-javanese-blue')
        ->set('category_id', (string) $category->id)
        ->set('blade_path', 'invitation-templates.adat-nusantara')
        ->set('is_premium', true)
        ->set('is_active', true)
        ->set('thumbnailUpload', $thumbnail)
        ->set('themeConfig', $themeConfig)
        ->call('save')
        ->assertHasNoErrors();

    $created = Template::where('slug', 'royal-javanese-blue')->first();

    expect($created)->not->toBeNull()
        ->and($created->template_key)->toBe('royal-javanese-blue')
        ->and($created->category_id)->toBe($category->id)
        ->and($created->is_premium)->toBeTrue()
        ->and($created->theme_config['primaryColor'])->toBe('#1D4ED8')
        ->and($created->theme_config['fontHeading'])->toBe('Cormorant Garamond')
        ->and($created->theme_config['buttonStyle'])->toBe('pill');

    Storage::disk('public')->assertExists($created->thumbnail_path);
});

test('admin create modal auto-syncs slug and template_key cleanly and rejects duplicate key', function () {
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);
    $category = Category::first();
    $admin = createTemplateAdmin();

    // Auto-fills both fields in kebab-case, manual override stops syncing only that field, reset restores both
    Volt::actingAs($admin)
        ->test('pages.admin.templates')
        ->call('openCreateModal')
        ->set('name', 'Senja Merona')
        ->assertSet('slug', 'senja-merona')
        ->assertSet('template_key', 'senja-merona')
        ->set('template_key', 'custom-senja-key')
        ->set('name', 'Senja Merona Baru')
        ->assertSet('slug', 'senja-merona-baru')
        ->assertSet('template_key', 'custom-senja-key')
        ->call('resetIdentifiersFromName')
        ->assertSet('slug', 'senja-merona-baru')
        ->assertSet('template_key', 'senja-merona-baru');

    // Duplicate template_key validation error
    Volt::actingAs($admin)
        ->test('pages.admin.templates')
        ->call('openCreateModal')
        ->set('name', 'Unik Baru')
        ->set('category_id', (string) $category->id)
        ->set('template_key', 'classic-floral-ivory')
        ->call('save')
        ->assertHasErrors(['template_key']);
});

test('admin can save locked themeConfig via json tab and invalid json or blade path is rejected', function () {
    $this->seed(CategorySeeder::class);
    $category = Category::first();
    $admin = createTemplateAdmin();

    // Reject unregistered blade path
    Volt::actingAs($admin)
        ->test('pages.admin.templates')
        ->call('openCreateModal')
        ->set('name', 'Bad Layout')
        ->set('category_id', (string) $category->id)
        ->set('blade_path', 'layouts.app')
        ->call('save')
        ->assertHasErrors(['blade_path']);

    // Reject malformed/invalid color JSON
    Volt::actingAs($admin)
        ->test('pages.admin.templates')
        ->call('openCreateModal')
        ->set('name', 'Bad Theme Json')
        ->set('category_id', (string) $category->id)
        ->call('switchThemeMode', 'json')
        ->set('themeConfigJson', '{"primaryColor":"not-hex"}')
        ->call('save')
        ->assertHasErrors(['themeConfigJson']);

    // Accept valid normalized JSON payload
    $validJson = json_encode([
        'primaryColor' => '#9A3412',
        'secondaryColor' => '#FFEDD5',
        'accentColor' => '#EA580C',
        'fontHeading' => 'Lora',
        'fontBody' => 'Plus Jakarta Sans',
        'backgroundPattern' => 'batik-01',
        'buttonStyle' => 'square',
        'buttonColor' => '#9A3412',
        'buttonTextColor' => '#FFFFFF',
        'sectionDivider' => 'arch',
    ]);

    Volt::actingAs($admin)
        ->test('pages.admin.templates')
        ->call('openCreateModal')
        ->set('name', 'Valid JSON Template')
        ->set('category_id', (string) $category->id)
        ->call('switchThemeMode', 'json')
        ->set('themeConfigJson', (string) $validJson)
        ->call('save')
        ->assertHasNoErrors();

    $template = Template::where('slug', 'valid-json-template')->first();
    expect($template)->not->toBeNull()
        ->and($template->theme_config['buttonStyle'])->toBe('square')
        ->and($template->theme_config['primaryColor'])->toBe('#9A3412');
});

test('admin template dynamic preview renders dummy invitation data with locked theme variables', function () {
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);
    $admin = createTemplateAdmin();

    $template = Template::where('slug', 'kirana-adat-nusantara')->firstOrFail();

    $this->actingAs($admin)
        ->get(route('admin.templates.preview', $template))
        ->assertOk()
        ->assertSee('Dina Lestari')
        ->assertSee('Raka Pratama')
        ->assertSee('--inv-primary: #7C2D12;', false)
        ->assertSee('Cormorant Garamond', false);
});

test('admin can edit, toggle status, and delete unused template with invitation guard', function () {
    Storage::fake('public');
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $admin = createTemplateAdmin();
    $template = Template::firstOrFail();
    $oldThumb = UploadedFile::fake()->image('old.png', 200, 200)->store('templates/thumbnails', 'public');
    $template->update(['thumbnail_path' => $oldThumb]);

    $newThumb = UploadedFile::fake()->image('new.png', 200, 200);

    Volt::actingAs($admin)
        ->test('pages.admin.templates')
        ->call('openEditModal', $template->id)
        ->set('name', 'Updated Classic Theme')
        ->set('thumbnailUpload', $newThumb)
        ->call('save')
        ->assertHasNoErrors()
        ->call('toggleStatus', $template->id);

    $template->refresh();
    expect($template->name)->toBe('Updated Classic Theme')
        ->and($template->is_active)->toBeFalse()
        ->and($template->thumbnail_path)->not->toBe($oldThumb);

    Storage::disk('public')->assertMissing($oldThumb);
    Storage::disk('public')->assertExists($template->thumbnail_path);

    // Block deletion if referenced in invitations table
    if (! Schema::hasTable('invitations')) {
        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('template_id');
            $table->string('status')->default('draft');
            $table->timestamps();
        });
    }

    DB::table('invitations')->insert([
        'user_id' => $admin->id,
        'template_id' => $template->id,
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Volt::actingAs($admin)
        ->test('pages.admin.templates')
        ->call('confirmDelete', $template->id)
        ->call('deleteTemplate')
        ->assertSee('tidak dapat dihapus karena sedang digunakan pada undangan user');

    expect(Template::find($template->id))->not->toBeNull();

    // Unlink and delete cleanly
    DB::table('invitations')->truncate();

    Volt::actingAs($admin)
        ->test('pages.admin.templates')
        ->call('confirmDelete', $template->id)
        ->call('deleteTemplate');

    expect(Template::find($template->id))->toBeNull();
    Storage::disk('public')->assertMissing($template->thumbnail_path);

    Schema::dropIfExists('invitations');
});

test('admin studio live preview renders pattern divider updates and applies color recommendations', function () {
    $this->seed(CategorySeeder::class);
    $admin = createTemplateAdmin();

    $floralCategory = Category::where('slug', 'floral')->firstOrFail();
    $adatCategory = Category::where('slug', 'adat-tradisional')->firstOrFail();

    Volt::actingAs($admin)
        ->test('pages.admin.templates')
        ->call('openCreateModal')
        ->set('name', 'Taman Hijau')
        ->set('themeConfig.primaryColor', '#3F624D')
        ->set('themeConfig.backgroundPattern', 'botanical-01')
        ->set('themeConfig.sectionDivider', 'arch')
        ->assertSee('Daun Botanical')
        ->assertSee('Bingkai Lengkung')
        ->assertSee('data-preview-divider="arch"', false)
        ->assertSee('Rustic Botanical Natural')
        ->call('applyColorHarmony')
        ->assertSet('themeConfig.primaryColor', '#3F624D')
        ->assertSet('themeConfig.buttonTextColor', '#FFFFFF')
        ->call('applyRecommendedTemplate')
        ->assertSet('blade_path', 'invitation-templates.rustic-garden')
        ->assertSet('themeConfig.backgroundPattern', 'botanical-01')
        ->assertSet('themeConfig.buttonStyle', 'pill')
        ->assertSet('category_id', (string) $floralCategory->id)
        ->call('applyPalettePreset', 'royal-navy-gold')
        ->assertSet('blade_path', 'invitation-templates.adat-nusantara')
        ->assertSet('themeConfig.primaryColor', '#1E3A8A')
        ->assertSet('themeConfig.accentColor', '#D4AF37')
        ->assertSet('category_id', (string) $adatCategory->id)
        ->call('save')
        ->assertHasNoErrors();

    $saved = Template::where('slug', 'taman-hijau')->first();
    expect($saved)->not->toBeNull()
        ->and($saved->blade_path)->toBe('invitation-templates.adat-nusantara')
        ->and($saved->theme_config['primaryColor'])->toBe('#1E3A8A')
        ->and($saved->theme_config['accentColor'])->toBe('#D4AF37');
});
