<?php

use App\Models\Category;
use App\Models\Invitation;
use App\Models\Template;
use App\Services\AdminTemplateStudioService;
use App\Services\ThemeConfigService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\TemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('admin template studio service filters catalog and calculates counts accurately', function () {
    $this->seed(CategorySeeder::class);
    $this->seed(TemplateSeeder::class);

    $service = app(AdminTemplateStudioService::class);
    $inactiveTemplate = Template::where('slug', 'classic-floral-ivory')->firstOrFail();
    $inactiveTemplate->update(['is_active' => false]);

    $counts = $service->getCatalogCounts();
    expect($counts['total'])->toBe(4)
        ->and($counts['active'])->toBe(3)
        ->and($counts['premium'])->toBe(2);

    $inactiveOnly = $service->getFilteredTemplates('inactive', 'all', 'all', '');
    expect($inactiveOnly)->toHaveCount(1)
        ->and($inactiveOnly->first()->slug)->toBe('classic-floral-ivory');

    $premiumOnly = $service->getFilteredTemplates('active', 'premium', 'all', 'Nusantara');
    expect($premiumOnly)->toHaveCount(1)
        ->and($premiumOnly->first()->slug)->toBe('kirana-adat-nusantara');

    $categoryFiltered = $service->getFilteredTemplates('all', 'all', (string) $inactiveTemplate->category_id, '');
    expect($categoryFiltered)->toHaveCount(1)
        ->and($categoryFiltered->first()->id)->toBe($inactiveTemplate->id);
});

test('admin template studio service normalizes identifiers and provides validation definitions', function () {
    $service = app(AdminTemplateStudioService::class);

    expect($service->normalizeIdentifiers('Classic Rose Floral', '', ''))->toBe([
        'slug' => 'classic-rose-floral',
        'template_key' => 'classic-rose-floral',
    ]);

    expect($service->normalizeIdentifiers('Classic Rose Floral', 'custom-slug', 'Royal_Key 01'))->toBe([
        'slug' => 'custom-slug',
        'template_key' => 'royal_key-01',
    ]);

    $rules = $service->validationRules(null, ['invitation-templates.classic-floral']);
    $messages = $service->validationMessages();

    expect($rules)->toHaveKeys(['name', 'slug', 'template_key', 'category_id', 'blade_path', 'thumbnailUpload'])
        ->and($messages)->toHaveKey('template_key.unique');
});

test('admin template studio service handles template save, thumbnail cleanup, toggle, and delete guard', function () {
    Storage::fake('public');
    $this->seed(CategorySeeder::class);

    $service = app(AdminTemplateStudioService::class);
    $theme = app(ThemeConfigService::class)->defaultConfig();
    $category = Category::firstOrFail();

    $firstThumb = UploadedFile::fake()->image('cover-1.png', 400, 300);
    $createdResult = $service->saveTemplate(null, [
        'category_id' => $category->id,
        'name' => 'Studio Service Theme',
        'slug' => 'studio-service-theme',
        'template_key' => 'studio-service-theme',
        'blade_path' => 'invitation-templates.classic-floral',
        'is_premium' => true,
        'is_active' => true,
    ], $theme, $firstThumb, null);

    $template = $createdResult['template'];
    $oldPath = $template->thumbnail_path;

    expect($createdResult['message'])->toContain('berhasil ditambahkan')
        ->and($oldPath)->not->toBeNull();
    Storage::disk('public')->assertExists($oldPath);

    $secondThumb = UploadedFile::fake()->image('cover-2.png', 400, 300);
    $updatedResult = $service->saveTemplate($template, [
        'category_id' => $category->id,
        'name' => 'Studio Service Theme V2',
        'slug' => 'studio-service-theme',
        'template_key' => 'studio-service-theme',
        'blade_path' => 'invitation-templates.classic-floral',
        'is_premium' => false,
        'is_active' => true,
    ], $theme, $secondThumb, $oldPath);

    $newPath = $updatedResult['template']->thumbnail_path;
    Storage::disk('public')->assertMissing($oldPath);
    Storage::disk('public')->assertExists($newPath);

    $toggleMessage = $service->toggleStatus($template);
    expect($toggleMessage)->toContain('dinonaktifkan')
        ->and($template->fresh()->is_active)->toBeFalse();

    $invitation = Invitation::factory()->create([
        'template_id' => $template->id,
    ]);

    $blocked = $service->deleteTemplate($template);
    expect($blocked['deleted'])->toBeFalse()
        ->and($blocked['message'])->toContain('tidak dapat dihapus');
    Storage::disk('public')->assertExists($newPath);

    $invitation->delete();

    $deleted = $service->deleteTemplate($template);
    expect($deleted['deleted'])->toBeTrue()
        ->and(Template::find($template->id))->toBeNull();
    Storage::disk('public')->assertMissing($newPath);
});
