<?php

use App\Models\Category;
use App\Models\Template;
use App\Services\AdminTemplateStudioService;
use App\Services\ThemeConfigService;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.app')] class extends Component
{
    use WithFileUploads;

    #[Url]
    public string $status = 'all';

    #[Url]
    public string $tier = 'all';

    #[Url]
    public string $categoryFilter = 'all';

    public string $search = '';

    public bool $showFormModal = false;

    public bool $showPreviewModal = false;

    public bool $showDeleteModal = false;

    public string $previewViewport = 'mobile';

    public ?int $editingId = null;

    public ?int $previewingId = null;

    public ?int $deletingId = null;

    public bool $slugManuallyEdited = false;

    public bool $templateKeyManuallyEdited = false;

    public ?string $feedbackMessage = null;

    public ?string $feedbackError = null;

    public string $name = '';

    public string $slug = '';

    public string $template_key = '';

    public int|string $category_id = '';

    public string $blade_path = 'invitation-templates.classic-floral';

    public bool $is_premium = false;

    public bool $is_active = true;

    public $thumbnailUpload = null;

    public ?string $existingThumbnail = null;

    public string $themeEditorMode = 'visual';

    /**
     * @var array<string, string>
     */
    public array $themeConfig = [];

    public string $themeConfigJson = '';

    public function mount(ThemeConfigService $themeService): void
    {
        $this->resetThemeState($themeService);
    }

    public function setStatus(string $status): void
    {
        $this->status = in_array($status, ['all', 'active', 'inactive'], true) ? $status : 'all';
    }

    public function setTier(string $tier): void
    {
        $this->tier = in_array($tier, ['all', 'free', 'premium'], true) ? $tier : 'all';
    }

    public function updatedName(string $value): void
    {
        if (! $this->editingId) {
            $generated = Str::slug($value);

            if (! $this->slugManuallyEdited) {
                $this->slug = $generated;
            }

            if (! $this->templateKeyManuallyEdited) {
                $this->template_key = $generated;
            }
        }
    }

    public function updatedSlug(string $value): void
    {
        $this->handleManualIdentifierUpdate('slug', 'slugManuallyEdited', $value);
    }

    public function updatedTemplateKey(string $value): void
    {
        $this->handleManualIdentifierUpdate('template_key', 'templateKeyManuallyEdited', $value);
    }

    public function resetIdentifiersFromName(): void
    {
        $generated = Str::slug($this->name);
        $this->slugManuallyEdited = false;
        $this->templateKeyManuallyEdited = false;
        $this->slug = $generated;
        $this->template_key = $generated;
    }

    public function updatedThemeConfig(): void
    {
        $this->syncThemeJsonFromConfig();
    }

    public function applyColorHarmony(ThemeConfigService $themeService): void
    {
        $suggestion = $themeService->suggestTemplateForPrimaryColor($this->themeConfig['primaryColor'] ?? '#8B5E3C');

        foreach (['primaryColor', 'secondaryColor', 'accentColor', 'buttonColor', 'buttonTextColor'] as $colorKey) {
            $this->themeConfig[$colorKey] = $suggestion['theme_config'][$colorKey];
        }

        $this->themeEditorMode = 'visual';
        $this->syncThemeJsonFromConfig();
    }

    public function applyRecommendedTemplate(ThemeConfigService $themeService): void
    {
        $suggestion = $themeService->suggestTemplateForPrimaryColor($this->themeConfig['primaryColor'] ?? '#8B5E3C');

        $this->applySuggestedPackage($suggestion);
    }

    public function applyPalettePreset(string $presetKey, ThemeConfigService $themeService): void
    {
        $preset = collect($themeService->curatedPalettePresets($this->themeConfig['primaryColor'] ?? null))
            ->firstWhere('key', $presetKey);

        if (! $preset) {
            return;
        }

        $this->applySuggestedPackage($preset);
    }

    public function switchThemeMode(string $mode, ThemeConfigService $themeService): void
    {
        $targetMode = $mode === 'json' ? 'json' : 'visual';

        if ($targetMode === $this->themeEditorMode) {
            return;
        }

        if ($targetMode === 'json') {
            $this->syncThemeJsonFromConfig();
            $this->themeEditorMode = 'json';

            return;
        }

        $decoded = json_decode($this->themeConfigJson, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $this->themeConfig = $themeService->resolveForRender($decoded);
        }

        $this->themeEditorMode = 'visual';
    }

    public function openCreateModal(ThemeConfigService $themeService): void
    {
        $this->resetFormState($themeService);
        $this->category_id = (string) (Category::ordered()->value('id') ?? '');
        $this->showFormModal = true;
    }

    public function openEditModal(int $templateId, ThemeConfigService $themeService): void
    {
        $template = Template::findOrFail($templateId);

        $this->resetFormState($themeService);
        $this->editingId = $template->id;
        $this->name = $template->name;
        $this->slug = $template->slug;
        $this->template_key = (string) ($template->template_key ?? $template->slug);
        $this->category_id = (string) $template->category_id;
        $this->blade_path = $template->blade_path;
        $this->is_premium = (bool) $template->is_premium;
        $this->is_active = (bool) $template->is_active;
        $this->existingThumbnail = $template->thumbnail_path;
        $this->slugManuallyEdited = true;
        $this->templateKeyManuallyEdited = true;
        $this->themeConfig = $themeService->resolveForRender($template->theme_config);
        $this->syncThemeJsonFromConfig();
        $this->showFormModal = true;
    }

    public function closeFormModal(ThemeConfigService $themeService): void
    {
        $this->showFormModal = false;
        $this->resetFormState($themeService);
    }

    public function removeThumbnail(): void
    {
        $this->existingThumbnail = null;
        $this->thumbnailUpload = null;
    }

    public function save(ThemeConfigService $themeService, AdminTemplateStudioService $studioService): void
    {
        $this->feedbackError = null;
        $identifiers = $studioService->normalizeIdentifiers($this->name, $this->slug, $this->template_key);
        $this->slug = $identifiers['slug'];
        $this->template_key = $identifiers['template_key'];

        $layoutKeys = array_keys($themeService->availableLayouts());
        $validated = $this->validate(
            $studioService->validationRules($this->editingId, $layoutKeys),
            $studioService->validationMessages(),
        );

        if (! $themeService->isValidBladePath($validated['blade_path'])) {
            $this->addError('blade_path', 'File layout Blade tidak ditemukan di server.');

            return;
        }

        $validatedTheme = $this->themeEditorMode === 'json'
            ? $themeService->parseJsonAndValidate($this->themeConfigJson)
            : $themeService->validateArray($this->themeConfig, 'themeConfig');

        $this->themeConfig = $validatedTheme;
        $this->syncThemeJsonFromConfig();

        $existing = $this->editingId ? Template::findOrFail($this->editingId) : null;
        $result = $studioService->saveTemplate(
            $existing,
            $validated,
            $validatedTheme,
            $this->thumbnailUpload,
            $this->existingThumbnail,
        );

        $this->feedbackMessage = $result['message'];
        $this->closeFormModal($themeService);
    }

    public function toggleStatus(int $templateId, AdminTemplateStudioService $studioService): void
    {
        $template = Template::findOrFail($templateId);

        $this->feedbackError = null;
        $this->feedbackMessage = $studioService->toggleStatus($template);
    }

    public function openPreview(int $templateId): void
    {
        $this->previewingId = $templateId;
        $this->previewViewport = 'mobile';
        $this->showPreviewModal = true;
    }

    public function closePreview(): void
    {
        $this->showPreviewModal = false;
        $this->previewingId = null;
    }

    public function confirmDelete(int $templateId): void
    {
        $this->deletingId = $templateId;
        $this->showDeleteModal = true;
    }

    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingId = null;
    }

    public function deleteTemplate(AdminTemplateStudioService $studioService): void
    {
        if (! $this->deletingId) {
            return;
        }

        $template = Template::findOrFail($this->deletingId);
        $result = $studioService->deleteTemplate($template);

        $this->closeDeleteModal();

        if (! $result['deleted']) {
            $this->feedbackMessage = null;
            $this->feedbackError = $result['message'];

            return;
        }

        $this->feedbackError = null;
        $this->feedbackMessage = $result['message'];
    }

    public function with(ThemeConfigService $themeService, AdminTemplateStudioService $studioService): array
    {
        $counts = $studioService->getCatalogCounts();
        $resolvedPreviewTheme = $themeService->resolveForRender($this->themeConfig);

        return [
            'templates' => $studioService->getFilteredTemplates($this->status, $this->tier, $this->categoryFilter, $this->search),
            'categories' => Category::ordered()->get(),
            'layouts' => $themeService->availableLayouts(),
            'fontHeadings' => ThemeConfigService::FONT_HEADINGS,
            'fontBodies' => ThemeConfigService::FONT_BODIES,
            'buttonStyles' => ThemeConfigService::BUTTON_STYLES,
            'backgroundPatterns' => ThemeConfigService::BACKGROUND_PATTERNS,
            'sectionDividers' => ThemeConfigService::SECTION_DIVIDERS,
            'totalCount' => $counts['total'],
            'activeCount' => $counts['active'],
            'premiumCount' => $counts['premium'],
            'previewingTemplate' => $this->previewingId ? Template::with('category')->find($this->previewingId) : null,
            'deletingTemplate' => $this->deletingId ? Template::find($this->deletingId) : null,
            'resolvedPreviewTheme' => $resolvedPreviewTheme,
            'previewPatternCss' => $themeService->patternCss($resolvedPreviewTheme),
            'previewButtonRadius' => $themeService->buttonBorderRadius($resolvedPreviewTheme),
            'colorRecommendation' => $themeService->suggestTemplateForPrimaryColor($resolvedPreviewTheme['primaryColor']),
            'palettePresets' => $themeService->curatedPalettePresets($resolvedPreviewTheme['primaryColor']),
        ];
    }

    private function handleManualIdentifierUpdate(string $field, string $flagProperty, string $value): void
    {
        if (trim($value) === '' && ! $this->editingId) {
            $this->{$flagProperty} = false;
            $this->{$field} = Str::slug($this->name);

            return;
        }

        $this->{$flagProperty} = true;
    }

    private function syncThemeJsonFromConfig(): void
    {
        $this->themeConfigJson = (string) json_encode($this->themeConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array{blade_path: string, category_slug: string, theme_config: array<string, string>}  $package
     */
    private function applySuggestedPackage(array $package): void
    {
        $this->themeConfig = $package['theme_config'];
        $this->blade_path = $package['blade_path'];

        if (! $this->editingId) {
            $matchedCategory = Category::where('slug', $package['category_slug'])->first();
            if ($matchedCategory) {
                $this->category_id = (string) $matchedCategory->id;
            }
        }

        $this->themeEditorMode = 'visual';
        $this->syncThemeJsonFromConfig();
    }

    private function resetThemeState(ThemeConfigService $themeService): void
    {
        $this->themeEditorMode = 'visual';
        $this->themeConfig = $themeService->defaultConfig();
        $this->syncThemeJsonFromConfig();
    }

    private function resetFormState(ThemeConfigService $themeService): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->name = '';
        $this->slug = '';
        $this->template_key = '';
        $this->category_id = '';
        $this->blade_path = 'invitation-templates.classic-floral';
        $this->is_premium = false;
        $this->is_active = true;
        $this->thumbnailUpload = null;
        $this->existingThumbnail = null;
        $this->slugManuallyEdited = false;
        $this->templateKeyManuallyEdited = false;
        $this->resetThemeState($themeService);
    }
}; ?>

<div>
    @assets
        <link href="{{ app(\App\Services\ThemeConfigService::class)->allAllowedFontsUrl() }}" rel="stylesheet">
    @endassets

    <x-slot name="header">
        Katalog Template
    </x-slot>

    <x-slot name="subtitle">
        Kelola desain template undangan, preview dinamis, dan konfigurasi themeConfig terkunci.
    </x-slot>

    <div class="flex flex-col gap-6">
        @if ($feedbackMessage)
            <div class="p-4 rounded-2xl bg-success/10 border border-success/25 text-sm text-foreground flex items-center justify-between gap-3">
                <span class="font-medium">{{ $feedbackMessage }}</span>
                <button type="button" wire:click="$set('feedbackMessage', null)" class="text-xs font-bold text-secondary hover:text-foreground cursor-pointer">Tutup</button>
            </div>
        @endif

        @if ($feedbackError)
            <div class="p-4 rounded-2xl bg-error/10 border border-error/25 text-sm text-foreground flex items-center justify-between gap-3">
                <span class="font-medium text-error">{{ $feedbackError }}</span>
                <button type="button" wire:click="$set('feedbackError', null)" class="text-xs font-bold text-secondary hover:text-foreground cursor-pointer">Tutup</button>
            </div>
        @endif

        <section class="bg-white rounded-3xl border border-border p-6 md:p-8 flex flex-col gap-6 shadow-sm">
            @include('admin.templates.partials.studio-toolbar')

            @if ($templates->isEmpty())
                <div class="rounded-2xl border border-dashed border-border bg-card-grey/30 p-10 text-center flex flex-col items-center">
                    <h3 class="font-bold text-lg text-foreground">Belum Ada Template Ditemukan</h3>
                    <p class="text-sm text-secondary mt-1 max-w-md">
                        Ubah filter pencarian atau tambahkan template baru dengan konfigurasi warna dan font terkunci.
                    </p>
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
                    @foreach ($templates as $template)
                        @include('admin.templates.partials.template-card', ['template' => $template])
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    @if ($showFormModal)
        @include('admin.templates.partials.form-modal')
    @endif

    @if ($showPreviewModal && $previewingTemplate)
        @include('admin.templates.partials.preview-modal')
    @endif

    @if ($showDeleteModal && $deletingTemplate)
        @include('admin.templates.partials.delete-modal')
    @endif
</div>
