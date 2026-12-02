<?php

use App\Models\Category;
use App\Models\Template;
use App\Services\ThemeConfigService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
        if (trim($value) === '' && ! $this->editingId) {
            $this->slugManuallyEdited = false;
            $this->slug = Str::slug($this->name);

            return;
        }

        $this->slugManuallyEdited = true;
    }

    public function updatedTemplateKey(string $value): void
    {
        if (trim($value) === '' && ! $this->editingId) {
            $this->templateKeyManuallyEdited = false;
            $this->template_key = Str::slug($this->name);

            return;
        }

        $this->templateKeyManuallyEdited = true;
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
        $this->themeConfigJson = (string) json_encode($this->themeConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    public function applyColorHarmony(ThemeConfigService $themeService): void
    {
        $suggestion = $themeService->suggestTemplateForPrimaryColor($this->themeConfig['primaryColor'] ?? '#8B5E3C');

        $this->themeConfig['primaryColor'] = $suggestion['theme_config']['primaryColor'];
        $this->themeConfig['secondaryColor'] = $suggestion['theme_config']['secondaryColor'];
        $this->themeConfig['accentColor'] = $suggestion['theme_config']['accentColor'];
        $this->themeConfig['buttonColor'] = $suggestion['theme_config']['buttonColor'];
        $this->themeConfig['buttonTextColor'] = $suggestion['theme_config']['buttonTextColor'];
        $this->themeEditorMode = 'visual';
        $this->themeConfigJson = (string) json_encode($this->themeConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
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
            $this->themeConfigJson = (string) json_encode($this->themeConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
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
        $this->themeConfigJson = (string) json_encode($this->themeConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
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

    public function save(ThemeConfigService $themeService): void
    {
        $this->feedbackError = null;
        $this->slug = Str::slug($this->slug !== '' ? $this->slug : $this->name);
        $this->template_key = trim($this->template_key) !== ''
            ? Str::lower(preg_replace('/\s+/', '-', trim($this->template_key)))
            : Str::slug($this->name);
        $layoutKeys = array_keys($themeService->availableLayouts());

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required',
                'string',
                'max:140',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('templates', 'slug')->ignore($this->editingId),
            ],
            'template_key' => [
                'required',
                'string',
                'max:140',
                'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/',
                Rule::unique('templates', 'template_key')->ignore($this->editingId),
            ],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'blade_path' => ['required', 'string', Rule::in($layoutKeys)],
            'is_premium' => ['boolean'],
            'is_active' => ['boolean'],
            'thumbnailUpload' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
        ], [
            'name.required' => 'Nama template wajib diisi.',
            'slug.required' => 'Slug template wajib diisi.',
            'slug.regex' => 'Slug hanya boleh berisi huruf kecil, angka, dan tanda hubung (-).',
            'slug.unique' => 'Slug template sudah digunakan.',
            'template_key.required' => 'Template key wajib diisi.',
            'template_key.regex' => 'Template key hanya boleh berisi huruf kecil, angka, tanda hubung (-), atau garis bawah (_).',
            'template_key.unique' => 'Template key sudah digunakan.',
            'category_id.required' => 'Kategori template wajib dipilih.',
            'category_id.exists' => 'Kategori yang dipilih tidak ditemukan.',
            'blade_path.in' => 'Layout Blade yang dipilih tidak terdaftar atau tidak tersedia.',
            'thumbnailUpload.image' => 'File thumbnail harus berupa gambar yang valid.',
            'thumbnailUpload.mimes' => 'Format thumbnail yang didukung adalah PNG, JPG, JPEG, atau WebP.',
            'thumbnailUpload.max' => 'Ukuran file thumbnail maksimal 5 MB.',
        ]);

        if (! $themeService->isValidBladePath($validated['blade_path'])) {
            $this->addError('blade_path', 'File layout Blade tidak ditemukan di server.');

            return;
        }

        $validatedTheme = $this->themeEditorMode === 'json'
            ? $themeService->parseJsonAndValidate($this->themeConfigJson)
            : $themeService->validateArray($this->themeConfig, 'themeConfig');

        $this->themeConfig = $validatedTheme;
        $this->themeConfigJson = (string) json_encode($validatedTheme, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $existing = $this->editingId ? Template::findOrFail($this->editingId) : null;
        $thumbnailPath = $this->resolveThumbnailForSave($existing);

        $payload = [
            'category_id' => (int) $validated['category_id'],
            'name' => trim($validated['name']),
            'slug' => $validated['slug'],
            'template_key' => $validated['template_key'],
            'thumbnail_path' => $thumbnailPath,
            'blade_path' => $validated['blade_path'],
            'is_premium' => (bool) $validated['is_premium'],
            'is_active' => (bool) $validated['is_active'],
            'theme_config' => $validatedTheme,
        ];

        if ($existing) {
            $existing->update($payload);
            $this->feedbackMessage = "Template \"{$existing->name}\" berhasil diperbarui.";
        } else {
            $created = Template::create($payload);
            $this->feedbackMessage = "Template \"{$created->name}\" berhasil ditambahkan dengan konfigurasi tema terkunci.";
        }

        $this->closeFormModal($themeService);
    }

    public function toggleStatus(int $templateId): void
    {
        $template = Template::findOrFail($templateId);
        $template->update(['is_active' => ! $template->is_active]);

        $this->feedbackError = null;
        $this->feedbackMessage = $template->is_active
            ? "Template \"{$template->name}\" diaktifkan."
            : "Template \"{$template->name}\" dinonaktifkan.";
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

    public function deleteTemplate(): void
    {
        if (! $this->deletingId) {
            return;
        }

        $template = Template::findOrFail($this->deletingId);

        if ($template->invitationsCount() > 0) {
            $this->closeDeleteModal();
            $this->feedbackMessage = null;
            $this->feedbackError = "Template \"{$template->name}\" tidak dapat dihapus karena sedang digunakan pada undangan user.";

            return;
        }

        if ($template->thumbnail_path) {
            Storage::disk('public')->delete($template->thumbnail_path);
        }

        $deletedName = $template->name;
        $template->delete();

        $this->closeDeleteModal();
        $this->feedbackError = null;
        $this->feedbackMessage = "Template \"{$deletedName}\" berhasil dihapus.";
    }

    public function with(ThemeConfigService $themeService): array
    {
        $query = Template::with('category')->ordered();

        if ($this->status === 'active') {
            $query->where('is_active', true);
        } elseif ($this->status === 'inactive') {
            $query->where('is_active', false);
        }

        if ($this->tier === 'free') {
            $query->where('is_premium', false);
        } elseif ($this->tier === 'premium') {
            $query->where('is_premium', true);
        }

        if ($this->categoryFilter !== 'all') {
            $query->where('category_id', (int) $this->categoryFilter);
        }

        if (trim($this->search) !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($subQuery) use ($term): void {
                $subQuery->where('name', 'like', $term)
                    ->orWhere('slug', 'like', $term)
                    ->orWhere('template_key', 'like', $term)
                    ->orWhere('blade_path', 'like', $term);
            });
        }

        $resolvedPreviewTheme = $themeService->resolveForRender($this->themeConfig);

        return [
            'templates' => $query->get(),
            'categories' => Category::ordered()->get(),
            'layouts' => $themeService->availableLayouts(),
            'fontHeadings' => ThemeConfigService::FONT_HEADINGS,
            'fontBodies' => ThemeConfigService::FONT_BODIES,
            'buttonStyles' => ThemeConfigService::BUTTON_STYLES,
            'backgroundPatterns' => ThemeConfigService::BACKGROUND_PATTERNS,
            'sectionDividers' => ThemeConfigService::SECTION_DIVIDERS,
            'totalCount' => Template::count(),
            'activeCount' => Template::where('is_active', true)->count(),
            'premiumCount' => Template::where('is_premium', true)->count(),
            'previewingTemplate' => $this->previewingId ? Template::with('category')->find($this->previewingId) : null,
            'deletingTemplate' => $this->deletingId ? Template::find($this->deletingId) : null,
            'resolvedPreviewTheme' => $resolvedPreviewTheme,
            'previewPatternCss' => $themeService->patternCss($resolvedPreviewTheme),
            'previewButtonRadius' => $themeService->buttonBorderRadius($resolvedPreviewTheme),
            'colorRecommendation' => $themeService->suggestTemplateForPrimaryColor($resolvedPreviewTheme['primaryColor']),
            'palettePresets' => $themeService->curatedPalettePresets($resolvedPreviewTheme['primaryColor']),
        ];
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
        $this->themeConfigJson = (string) json_encode($this->themeConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    private function resolveThumbnailForSave(?Template $existingTemplate): ?string
    {
        if ($this->thumbnailUpload) {
            if ($existingTemplate?->thumbnail_path) {
                Storage::disk('public')->delete($existingTemplate->thumbnail_path);
            }

            return $this->thumbnailUpload->store('templates/thumbnails', 'public');
        }

        if ($this->existingThumbnail) {
            return $this->existingThumbnail;
        }

        if ($existingTemplate?->thumbnail_path) {
            Storage::disk('public')->delete($existingTemplate->thumbnail_path);
        }

        return null;
    }

    private function resetThemeState(ThemeConfigService $themeService): void
    {
        $this->themeEditorMode = 'visual';
        $this->themeConfig = $themeService->defaultConfig();
        $this->themeConfigJson = (string) json_encode($this->themeConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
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

        <!-- Studio Toolbar & Filters -->
        <section class="bg-white rounded-3xl border border-border p-6 md:p-8 flex flex-col gap-6 shadow-sm">
            <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-secondary">Template Studio</p>
                    <h2 class="text-2xl font-bold text-foreground mt-1">
                        Kelola Katalog &amp; Tema Terkunci
                    </h2>
                    <p class="text-sm text-secondary mt-1 max-w-2xl">
                        Setiap template mengunci warna, tipografi, dan gaya tombol melalui JSON <code class="font-mono text-foreground">theme_config</code> sehingga hasil desain tetap konsisten di halaman publik.
                    </p>
                </div>

                <button
                    type="button"
                    wire:click="openCreateModal"
                    class="shrink-0 inline-flex items-center justify-center gap-2 px-6 py-3 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-sm transition-colors shadow-sm shadow-primary/20 cursor-pointer"
                >
                    <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M5 12h14" />
                        <path d="M12 5v14" />
                    </svg>
                    Template Baru
                </button>
            </div>

            <!-- Filter Bar -->
            <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4 pt-2 border-t border-border">
                <div class="flex flex-wrap items-center gap-2">
                    @foreach ([
                        'all' => 'Semua (' . $totalCount . ')',
                        'active' => 'Aktif (' . $activeCount . ')',
                        'inactive' => 'Nonaktif',
                    ] as $key => $label)
                        <button
                            type="button"
                            wire:click="setStatus('{{ $key }}')"
                            class="px-4 py-2 rounded-full text-xs sm:text-sm font-medium transition-all cursor-pointer {{ $status === $key ? 'bg-foreground text-white shadow-sm' : 'bg-muted/70 text-secondary hover:text-foreground' }}"
                        >
                            {{ $label }}
                        </button>
                    @endforeach

                    <span class="hidden sm:inline-block h-5 w-px bg-border mx-1"></span>

                    @foreach ([
                        'all' => 'Semua Tier',
                        'free' => 'Gratis',
                        'premium' => 'Premium (' . $premiumCount . ')',
                    ] as $key => $label)
                        <button
                            type="button"
                            wire:click="setTier('{{ $key }}')"
                            class="px-4 py-2 rounded-full text-xs sm:text-sm font-medium transition-all cursor-pointer {{ $tier === $key ? 'bg-primary text-white shadow-sm' : 'bg-white border border-border text-secondary hover:border-primary hover:text-primary' }}"
                        >
                            {{ $label }}
                        </button>
                    @endforeach
                </div>

                <div class="flex flex-col sm:flex-row gap-3 w-full xl:w-auto">
                    <select
                        wire:model.live="categoryFilter"
                        class="px-4 py-2.5 bg-muted/50 border border-border rounded-full text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                    >
                        <option value="all">Semua Kategori</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                    </select>

                    <input
                        type="search"
                        wire:model.live.debounce.250ms="search"
                        placeholder="Cari nama, slug, atau layout..."
                        class="w-full sm:w-64 px-4 py-2.5 bg-muted/50 border border-border rounded-full text-sm text-foreground placeholder:text-secondary outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                    />
                </div>
            </div>

            <!-- Template Grid -->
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
                        @php
                            $cfg = $template->theme_config ?? [];
                            $pColor = $cfg['primaryColor'] ?? '#8B5E3C';
                            $sColor = $cfg['secondaryColor'] ?? '#F5E6D3';
                            $aColor = $cfg['accentColor'] ?? '#D4A574';
                        @endphp
                        <article class="rounded-2xl border border-border bg-white overflow-hidden flex flex-col hover:border-primary/40 hover:shadow-lg hover:shadow-black/5 transition-all">
                            <!-- Preview Cover Area -->
                            <div class="relative aspect-[16/10] bg-muted overflow-hidden border-b border-border">
                                @if ($template->thumbnailUrl())
                                    <img src="{{ $template->thumbnailUrl() }}" alt="{{ $template->name }}" class="w-full h-full object-cover">
                                @else
                                    <div class="w-full h-full p-5 flex flex-col items-center justify-center text-center" style="background-color: {{ $sColor }};">
                                        <div class="px-5 py-4 rounded-2xl bg-white/90 border shadow-sm max-w-[210px] w-full" style="border-color: {{ $aColor }};">
                                            <p class="text-[9px] uppercase tracking-[0.22em] font-semibold" style="color: {{ $pColor }};">Locked Theme</p>
                                            <p class="mt-1 font-bold text-base truncate" style="color: {{ $pColor }}; font-family: '{{ $cfg['fontHeading'] ?? 'Playfair Display' }}', serif;">
                                                Dina &amp; Raka
                                            </p>
                                            <p class="text-[10px] text-secondary mt-1 truncate">{{ $cfg['fontHeading'] ?? 'Playfair Display' }}</p>
                                        </div>
                                    </div>
                                @endif

                                <div class="absolute top-3 left-3 flex items-center gap-1.5 flex-wrap">
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-white/95 text-foreground shadow-sm">
                                        {{ $template->category?->name ?? 'Tanpa Kategori' }}
                                    </span>
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider {{ $template->is_premium ? 'bg-primary text-white' : 'bg-white/95 text-success' }} shadow-sm">
                                        {{ $template->is_premium ? 'Premium' : 'Gratis' }}
                                    </span>
                                </div>

                                <span class="absolute top-3 right-3 px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider {{ $template->is_active ? 'bg-success/90 text-white' : 'bg-foreground/80 text-white' }}">
                                    {{ $template->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </div>

                            <!-- Card Metadata -->
                            <div class="p-5 flex-1 flex flex-col gap-3">
                                <div>
                                    <h3 class="font-bold text-lg text-foreground truncate">{{ $template->name }}</h3>
                                    <p class="text-xs font-mono text-secondary mt-0.5 truncate">
                                        {{ $template->slug }} &bull; <span class="text-foreground/70">{{ $template->template_key }}</span>
                                    </p>
                                </div>

                                <div class="flex items-center justify-between gap-2 rounded-xl bg-card-grey/50 border border-border px-3 py-2 text-xs">
                                    <span class="text-secondary truncate">{{ $layouts[$template->blade_path]['label'] ?? $template->blade_path }}</span>
                                    <div class="flex items-center gap-1 shrink-0" title="Palet Warna Terkunci">
                                        <span class="size-3.5 rounded-full ring-1 ring-black/10" style="background-color: {{ $pColor }};"></span>
                                        <span class="size-3.5 rounded-full ring-1 ring-black/10" style="background-color: {{ $sColor }};"></span>
                                        <span class="size-3.5 rounded-full ring-1 ring-black/10" style="background-color: {{ $aColor }};"></span>
                                    </div>
                                </div>

                                <p class="text-[11px] text-secondary truncate">
                                    Font: <span class="font-semibold text-foreground">{{ $cfg['fontHeading'] ?? '-' }}</span> / {{ $cfg['fontBody'] ?? '-' }} &bull; Tombol: {{ $cfg['buttonStyle'] ?? 'rounded' }}
                                </p>

                                <!-- Card Actions -->
                                <div class="mt-auto pt-3 border-t border-border flex flex-wrap items-center gap-1.5">
                                    <button
                                        type="button"
                                        wire:click="openPreview({{ $template->id }})"
                                        class="px-3.5 py-1.5 rounded-xl bg-primary/10 text-primary text-xs font-bold hover:bg-primary/20 transition-colors cursor-pointer"
                                    >
                                        Preview
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="openEditModal({{ $template->id }})"
                                        class="px-3 py-1.5 rounded-xl bg-white ring-1 ring-border text-xs font-semibold text-foreground hover:bg-muted transition-colors cursor-pointer"
                                    >
                                        Edit
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="toggleStatus({{ $template->id }})"
                                        class="px-3 py-1.5 rounded-xl bg-white ring-1 ring-border text-xs font-semibold text-foreground hover:bg-muted transition-colors cursor-pointer"
                                    >
                                        {{ $template->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="confirmDelete({{ $template->id }})"
                                        class="px-3 py-1.5 rounded-xl bg-error/10 text-xs font-semibold text-error hover:bg-error/20 transition-colors cursor-pointer ml-auto"
                                    >
                                        Hapus
                                    </button>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    <!-- Create / Edit Template + Locked themeConfig Modal (Matched with Reference Editor UI) -->
    @if ($showFormModal)
        <div class="fixed inset-0 bg-black/60 z-[100] flex items-center justify-center p-4 backdrop-blur-sm">
            <div class="bg-white rounded-3xl w-full max-w-4xl max-h-[92vh] overflow-y-auto shadow-2xl">
                <div class="px-6 py-5 border-b border-border flex items-start justify-between sticky top-0 bg-white z-20">
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-wider text-secondary">Editor Template</p>
                        <h3 class="font-bold text-2xl text-foreground mt-0.5">
                            {{ $editingId ? 'Edit Template' : 'Buat Template Baru' }}
                        </h3>
                    </div>
                    <button type="button" wire:click="closeFormModal" class="size-9 rounded-full hover:bg-muted flex items-center justify-center text-secondary cursor-pointer">
                        <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 6 6 18" />
                            <path d="m6 6 12 12" />
                        </svg>
                    </button>
                </div>

                <form
                    wire:submit="save"
                    wire:key="template-form-{{ $editingId ?? 'create' }}"
                    x-data="{
                        isEditing: {{ $editingId ? 'true' : 'false' }},
                        slugEdited: {{ $slugManuallyEdited ? 'true' : 'false' }},
                        keyEdited: {{ $templateKeyManuallyEdited ? 'true' : 'false' }},
                        slugify(value) {
                            return (value || '').toString()
                                .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                                .toLowerCase().trim()
                                .replace(/[^a-z0-9]+/g, '-')
                                .replace(/^-+|-+$/g, '');
                        },
                        syncFromName(value) {
                            if (this.isEditing) return;
                            const generated = this.slugify(value);
                            if (!this.slugEdited) {
                                $wire.set('slug', generated, false);
                                if (this.$refs.slugInput) this.$refs.slugInput.value = generated;
                            }
                            if (!this.keyEdited) {
                                $wire.set('template_key', generated, false);
                                if (this.$refs.keyInput) this.$refs.keyInput.value = generated;
                            }
                        },
                        onSlugInput(value) {
                            if (value.trim() === '' && !this.isEditing) {
                                this.slugEdited = false;
                                const generated = this.slugify(this.$refs.nameInput?.value || '');
                                $wire.set('slug', generated, false);
                                $wire.set('slugManuallyEdited', false, false);
                                if (this.$refs.slugInput) this.$refs.slugInput.value = generated;
                            } else {
                                this.slugEdited = true;
                                $wire.set('slugManuallyEdited', true, false);
                            }
                        },
                        onKeyInput(value) {
                            if (value.trim() === '' && !this.isEditing) {
                                this.keyEdited = false;
                                const generated = this.slugify(this.$refs.nameInput?.value || '');
                                $wire.set('template_key', generated, false);
                                $wire.set('templateKeyManuallyEdited', false, false);
                                if (this.$refs.keyInput) this.$refs.keyInput.value = generated;
                            } else {
                                this.keyEdited = true;
                                $wire.set('templateKeyManuallyEdited', true, false);
                            }
                        },
                        resetFromName() {
                            const generated = this.slugify(this.$refs.nameInput?.value || '');
                            this.slugEdited = false;
                            this.keyEdited = false;
                            $wire.set('slug', generated, false);
                            $wire.set('template_key', generated, false);
                            $wire.set('slugManuallyEdited', false, false);
                            $wire.set('templateKeyManuallyEdited', false, false);
                            if (this.$refs.slugInput) this.$refs.slugInput.value = generated;
                            if (this.$refs.keyInput) this.$refs.keyInput.value = generated;
                        }
                    }"
                    class="p-6 flex flex-col gap-5"
                >
                    <!-- Row 1 & 2: Name, Slug, Template Key, Category -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="flex flex-col gap-1.5">
                            <label for="tpl-name" class="text-xs font-medium text-secondary">Nama Template</label>
                            <input
                                wire:model="name"
                                x-ref="nameInput"
                                @input="syncFromName($event.target.value)"
                                id="tpl-name"
                                type="text"
                                placeholder="Classic Floral"
                                class="w-full bg-white border border-border rounded-xl px-4 py-2.5 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                            />
                            <x-input-error :messages="$errors->get('name')" />
                        </div>

                        <div class="flex flex-col gap-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <label for="tpl-slug" class="text-xs font-medium text-secondary">Slug</label>
                                <button
                                    type="button"
                                    x-show="!isEditing && (slugEdited || keyEdited)"
                                    @click="resetFromName()"
                                    class="text-[11px] font-semibold text-primary hover:underline cursor-pointer"
                                    style="display: none;"
                                >
                                    Sinkronkan dari nama
                                </button>
                            </div>
                            <input
                                wire:model="slug"
                                x-ref="slugInput"
                                @input="onSlugInput($event.target.value)"
                                id="tpl-slug"
                                type="text"
                                placeholder="classic-floral"
                                class="w-full bg-white border border-border rounded-xl px-4 py-2.5 text-sm font-mono text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                            />
                            <x-input-error :messages="$errors->get('slug')" />
                        </div>

                        <div class="flex flex-col gap-1.5">
                            <label for="tpl-key" class="text-xs font-medium text-secondary">Template Key</label>
                            <input
                                wire:model="template_key"
                                x-ref="keyInput"
                                @input="onKeyInput($event.target.value)"
                                id="tpl-key"
                                type="text"
                                placeholder="classic-floral"
                                class="w-full bg-white border border-border rounded-xl px-4 py-2.5 text-sm font-mono text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                            />
                            <x-input-error :messages="$errors->get('template_key')" />
                        </div>

                        <div class="flex flex-col gap-1.5">
                            <label for="tpl-category" class="text-xs font-medium text-secondary">Kategori</label>
                            <select
                                wire:model="category_id"
                                id="tpl-category"
                                class="w-full bg-white border border-border rounded-xl px-4 py-2.5 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                            >
                                <option value="">Pilih kategori...</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}">
                                        {{ $category->name }}{{ $category->is_active ? '' : ' (Diarsipkan)' }}
                                    </option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('category_id')" />
                        </div>

                        <!-- Row 3: Status & Preview Image -->
                        <div class="flex flex-col gap-1.5">
                            <label for="tpl-status" class="text-xs font-medium text-secondary">Status</label>
                            <select
                                wire:model="is_active"
                                id="tpl-status"
                                class="w-full bg-white border border-border rounded-xl px-4 py-2.5 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                            >
                                <option value="0">Draft (Nonaktif)</option>
                                <option value="1">Aktif</option>
                            </select>
                            <x-input-error :messages="$errors->get('is_active')" />
                        </div>

                        <div class="flex flex-col gap-1.5">
                            <label for="tpl-thumbnail" class="text-xs font-medium text-secondary">Preview Image</label>
                            <div class="rounded-xl border border-border bg-white px-3 py-2 flex items-center gap-3">
                                <label
                                    for="tpl-thumbnail"
                                    class="px-4 py-1.5 rounded-full bg-primary hover:bg-primary-hover text-white text-xs font-bold cursor-pointer shrink-0 transition-colors"
                                >
                                    Browse...
                                </label>
                                <span class="text-xs text-secondary truncate flex-1">
                                    @if ($thumbnailUpload)
                                        {{ $thumbnailUpload->getClientOriginalName() }}
                                    @elseif ($existingThumbnail)
                                        Thumbnail tersimpan
                                    @else
                                        Belum ada file dipilih.
                                    @endif
                                </span>
                                @if ($existingThumbnail || $thumbnailUpload)
                                    <button type="button" wire:click="removeThumbnail" class="text-xs font-bold text-error hover:underline cursor-pointer shrink-0">
                                        Hapus
                                    </button>
                                @endif
                                <input
                                    wire:model="thumbnailUpload"
                                    id="tpl-thumbnail"
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp"
                                    class="sr-only"
                                />
                            </div>
                            <p class="text-[11px] text-secondary">Unggah gambar preview (PNG/JPG/WebP, maks 5MB).</p>
                            <x-input-error :messages="$errors->get('thumbnailUpload')" />
                        </div>

                        <!-- Row 4: Blade Layout & Premium Tier -->
                        <div class="flex flex-col gap-1.5">
                            <label for="tpl-blade-path" class="text-xs font-medium text-secondary">Layout Varian (Blade Path)</label>
                            <select
                                wire:model.live="blade_path"
                                id="tpl-blade-path"
                                class="w-full bg-white border border-border rounded-xl px-4 py-2.5 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                            >
                                @foreach ($layouts as $path => $meta)
                                    <option value="{{ $path }}">{{ $meta['label'] }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('blade_path')" />
                        </div>

                        <div class="flex flex-col gap-1.5">
                            <label for="tpl-premium" class="text-xs font-medium text-secondary">Akses Paket</label>
                            <select
                                wire:model="is_premium"
                                id="tpl-premium"
                                class="w-full bg-white border border-border rounded-xl px-4 py-2.5 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                            >
                                <option value="0">Gratis (Semua Paket)</option>
                                <option value="1">Premium (Paket Berbayar)</option>
                            </select>
                            <x-input-error :messages="$errors->get('is_premium')" />
                        </div>
                    </div>

                    <!-- Section 2: 2-Column Locked Theme Settings & Live Theme Preview -->
                    <div class="rounded-2xl border border-border bg-card-grey/25 p-5 grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                        <!-- Left Column: Locked theme settings -->
                        <div class="lg:col-span-6 flex flex-col gap-4">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <h4 class="font-bold text-sm text-foreground">Pengaturan Tema Terkunci</h4>
                                    <p class="text-[11px] text-secondary mt-0.5 leading-relaxed">Atur palet, font, dan gaya tombol. Tersimpan sebagai JSON <code class="font-mono">theme_config</code>.</p>
                                </div>
                                <div class="inline-flex rounded-full bg-white p-0.5 border border-border shrink-0">
                                    <button
                                        type="button"
                                        wire:click="switchThemeMode('visual')"
                                        class="px-3 py-1 rounded-full text-[11px] font-bold transition-colors cursor-pointer {{ $themeEditorMode === 'visual' ? 'bg-foreground text-white' : 'text-secondary hover:text-foreground' }}"
                                    >
                                        Visual
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="switchThemeMode('json')"
                                        class="px-3 py-1 rounded-full text-[11px] font-bold transition-colors cursor-pointer {{ $themeEditorMode === 'json' ? 'bg-foreground text-white' : 'text-secondary hover:text-foreground' }}"
                                    >
                                        JSON
                                    </button>
                                </div>
                            </div>

                            @if ($themeEditorMode === 'visual')
                                <div class="flex flex-col gap-3">
                                    @foreach ([
                                        'primaryColor' => 'Primary',
                                        'secondaryColor' => 'Secondary',
                                        'accentColor' => 'Accent',
                                        'buttonColor' => 'Button',
                                        'buttonTextColor' => 'Button Text',
                                    ] as $field => $label)
                                        <div class="flex flex-col gap-1">
                                            <div class="flex items-center justify-between gap-2">
                                                <label class="text-[11px] font-medium text-secondary">{{ $label }}</label>
                                                @if ($field === 'primaryColor')
                                                    <span class="text-[10px] font-medium text-primary">Memperbarui rekomendasi tema</span>
                                                @endif
                                            </div>
                                            <div class="flex items-center gap-3 bg-white border border-border rounded-xl px-3 py-2">
                                                <input
                                                    type="color"
                                                    wire:model.live.debounce.150ms="themeConfig.{{ $field }}"
                                                    class="size-7 rounded-lg border border-border p-0 cursor-pointer shrink-0 bg-transparent"
                                                />
                                                <input
                                                    type="text"
                                                    wire:model.live.debounce.150ms="themeConfig.{{ $field }}"
                                                    placeholder="#165DFF"
                                                    class="w-full text-xs font-mono text-foreground outline-none uppercase"
                                                />
                                            </div>
                                            <x-input-error :messages="$errors->get('themeConfig.' . $field)" />
                                        </div>
                                    @endforeach

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
                                        <div class="flex flex-col gap-1">
                                            <label class="text-[11px] font-medium text-secondary">Font Heading</label>
                                            <select wire:model.live="themeConfig.fontHeading" class="w-full bg-white border border-border rounded-xl px-3 py-2 text-xs text-foreground">
                                                @foreach ($fontHeadings as $font)
                                                    <option value="{{ $font }}">{{ $font }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="flex flex-col gap-1">
                                            <label class="text-[11px] font-medium text-secondary">Font Body</label>
                                            <select wire:model.live="themeConfig.fontBody" class="w-full bg-white border border-border rounded-xl px-3 py-2 text-xs text-foreground">
                                                @foreach ($fontBodies as $font)
                                                    <option value="{{ $font }}">{{ $font }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="flex flex-col gap-1">
                                            <label class="text-[11px] font-medium text-secondary">Button Style</label>
                                            <select wire:model.live="themeConfig.buttonStyle" class="w-full bg-white border border-border rounded-xl px-3 py-2 text-xs text-foreground">
                                                @foreach ($buttonStyles as $key => $label)
                                                    <option value="{{ $key }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="flex flex-col gap-1">
                                            <label class="text-[11px] font-medium text-secondary">Background Pattern</label>
                                            <select wire:model.live="themeConfig.backgroundPattern" class="w-full bg-white border border-border rounded-xl px-3 py-2 text-xs text-foreground">
                                                @foreach ($backgroundPatterns as $key => $label)
                                                    <option value="{{ $key }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="flex flex-col gap-1 sm:col-span-2">
                                            <label class="text-[11px] font-medium text-secondary">Section Divider</label>
                                            <select wire:model.live="themeConfig.sectionDivider" class="w-full bg-white border border-border rounded-xl px-3 py-2 text-xs text-foreground">
                                                @foreach ($sectionDividers as $key => $label)
                                                    <option value="{{ $key }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            @else
                                <div class="flex flex-col gap-2">
                                    <label for="tpl-theme-json" class="text-xs font-medium text-secondary">Struktur JSON theme_config</label>
                                    <textarea
                                        wire:model="themeConfigJson"
                                        id="tpl-theme-json"
                                        rows="12"
                                        class="w-full bg-white border border-border rounded-xl p-3.5 text-xs font-mono text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                                    ></textarea>
                                    <x-input-error :messages="$errors->get('themeConfigJson')" />
                                </div>
                            @endif
                        </div>

                        <!-- Right Column: LIVE THEME PREVIEW + Smart Palette Recommendations -->
                        <div class="lg:col-span-6 flex flex-col gap-4">
                            <div class="rounded-2xl bg-white border border-border p-4 flex flex-col gap-3.5 shadow-sm">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 text-[11px] font-bold uppercase tracking-wider text-secondary">
                                        <svg class="size-4 text-primary" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <circle cx="12" cy="12" r="10" />
                                            <circle cx="12" cy="12" r="4" />
                                        </svg>
                                        <span>Live Theme Preview</span>
                                    </div>
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-card-grey/50 border border-border text-[10px] font-mono text-secondary">
                                        <span class="size-2.5 rounded-full border border-black/10" style="background-color: {{ $resolvedPreviewTheme['buttonColor'] }};"></span>
                                        Btn {{ $resolvedPreviewTheme['buttonColor'] }}
                                    </span>
                                </div>

                                <!-- 3 Swatch Boxes matching reference UI -->
                                <div class="grid grid-cols-3 gap-2">
                                    @foreach ([
                                        'Primary' => $resolvedPreviewTheme['primaryColor'],
                                        'Secondary' => $resolvedPreviewTheme['secondaryColor'],
                                        'Accent' => $resolvedPreviewTheme['accentColor'],
                                    ] as $swatchLabel => $hex)
                                        <div class="rounded-xl border border-border p-2.5 flex items-center gap-2 bg-card-grey/30">
                                            <span class="w-1.5 h-8 rounded-full shrink-0 border border-black/10" style="background-color: {{ $hex }};"></span>
                                            <div class="min-w-0">
                                                <p class="text-[9px] font-bold uppercase tracking-wider text-secondary truncate">{{ $swatchLabel }}</p>
                                                <p class="text-[11px] font-mono font-bold text-foreground truncate">{{ $hex }}</p>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>

                                <!-- Font, Layout & Surface Boxes -->
                                <div class="grid grid-cols-2 gap-2.5">
                                    <div class="rounded-xl border border-border p-3 bg-card-grey/20">
                                        <p class="text-[10px] font-bold uppercase tracking-wider text-secondary">Font Family</p>
                                        <p class="text-xs font-bold text-foreground mt-1 truncate" style="font-family: '{{ $resolvedPreviewTheme['fontHeading'] }}', Georgia, serif;">
                                            {{ $resolvedPreviewTheme['fontHeading'] }}
                                        </p>
                                        <p class="text-[11px] text-secondary truncate" style="font-family: '{{ $resolvedPreviewTheme['fontBody'] }}', sans-serif;">
                                            {{ $resolvedPreviewTheme['fontBody'] }}
                                        </p>
                                    </div>
                                    <div class="rounded-xl border border-border p-3 bg-card-grey/20">
                                        <p class="text-[10px] font-bold uppercase tracking-wider text-secondary">Layout &amp; Tombol</p>
                                        <p class="text-xs font-bold text-foreground mt-1 truncate">{{ $layouts[$blade_path]['label'] ?? 'Default' }}</p>
                                        <p class="text-[11px] text-secondary truncate">{{ $buttonStyles[$resolvedPreviewTheme['buttonStyle']] ?? 'Rounded (12px)' }}</p>
                                    </div>
                                    <div class="rounded-xl border border-border p-3 bg-card-grey/20 col-span-2 flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <p class="text-[10px] font-bold uppercase tracking-wider text-secondary">Background Pattern</p>
                                            <p class="text-xs font-semibold text-foreground mt-0.5">{{ $backgroundPatterns[$resolvedPreviewTheme['backgroundPattern']] ?? 'Polos Minimalis' }}</p>
                                        </div>
                                        <div class="text-right">
                                            <p class="text-[10px] font-bold uppercase tracking-wider text-secondary">Section Divider</p>
                                            <p class="text-xs font-semibold text-foreground mt-0.5">{{ $sectionDividers[$resolvedPreviewTheme['sectionDivider']] ?? 'Garis Lurus' }}</p>
                                        </div>
                                    </div>
                                </div>

                                <!-- Visual Sample Card (with real Pattern, Divider, Layout cue, and Google Fonts) -->
                                @php
                                    $isMinimalLayout = $blade_path === 'invitation-templates.modern-minimalist';
                                    $isAdatLayout = $blade_path === 'invitation-templates.adat-nusantara';
                                    $isRusticLayout = $blade_path === 'invitation-templates.rustic-garden';
                                @endphp
                                <div
                                    class="{{ $isMinimalLayout ? 'rounded-xl text-left' : 'rounded-2xl text-center' }} border p-5 transition-all"
                                    style="background-color: {{ $resolvedPreviewTheme['secondaryColor'] }}; border-color: {{ $resolvedPreviewTheme['accentColor'] }}; {{ $previewPatternCss }}"
                                >
                                    <div class="{{ $isAdatLayout ? 'border border-dashed rounded-xl p-4 bg-white/75' : ($isMinimalLayout ? 'border-l-2 pl-4 py-1 bg-white/70 rounded-r-xl' : 'rounded-xl p-3 bg-white/70') }} backdrop-blur-[1px] space-y-2.5" style="border-color: {{ $resolvedPreviewTheme['accentColor'] }};">
                                        <div class="flex items-center {{ $isMinimalLayout ? 'justify-between' : 'justify-center' }} gap-2">
                                            <p class="text-[10px] uppercase tracking-[0.22em] font-bold" style="color: {{ $resolvedPreviewTheme['primaryColor'] }}; font-family: '{{ $resolvedPreviewTheme['fontBody'] }}', sans-serif;">
                                                {{ $isRusticLayout ? 'Botanical Wedding' : ($isAdatLayout ? 'Walimatul Ursy' : ($isMinimalLayout ? 'Wedding Editorial' : 'The Wedding Of')) }}
                                            </p>
                                        </div>

                                        <h5
                                            class="text-2xl font-bold leading-snug"
                                            style="color: {{ $resolvedPreviewTheme['primaryColor'] }}; font-family: '{{ $resolvedPreviewTheme['fontHeading'] }}', Georgia, serif;"
                                        >
                                            Dina &amp; Raka
                                        </h5>

                                        <p class="text-xs text-slate-600" style="font-family: '{{ $resolvedPreviewTheme['fontBody'] }}', sans-serif;">
                                            Minggu, 18 Oktober 2026 &bull; Jakarta
                                        </p>

                                        <!-- Visual Section Divider -->
                                        <div class="py-1" data-preview-divider="{{ $resolvedPreviewTheme['sectionDivider'] }}">
                                            @if ($resolvedPreviewTheme['sectionDivider'] === 'wave')
                                                <div class="flex items-center justify-center gap-2">
                                                    <span class="h-px flex-1" style="background-color: {{ $resolvedPreviewTheme['accentColor'] }};"></span>
                                                    <svg class="size-5 shrink-0" style="color: {{ $resolvedPreviewTheme['primaryColor'] }};" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                                        <path d="M2 12c2.5-4 5.5-4 8 0s5.5 4 8 0 4-2 4-2" />
                                                    </svg>
                                                    <span class="h-px flex-1" style="background-color: {{ $resolvedPreviewTheme['accentColor'] }};"></span>
                                                </div>
                                            @elseif ($resolvedPreviewTheme['sectionDivider'] === 'curve')
                                                <div class="h-1.5 w-20 {{ $isMinimalLayout ? '' : 'mx-auto' }} rounded-full" style="background-color: {{ $resolvedPreviewTheme['accentColor'] }};"></div>
                                            @elseif ($resolvedPreviewTheme['sectionDivider'] === 'arch')
                                                <div class="flex {{ $isMinimalLayout ? 'justify-start' : 'justify-center' }}">
                                                    <span class="px-3 py-0.5 text-[9px] font-bold uppercase tracking-[0.2em] rounded-full border" style="border-color: {{ $resolvedPreviewTheme['accentColor'] }}; color: {{ $resolvedPreviewTheme['primaryColor'] }}; background-color: {{ $resolvedPreviewTheme['secondaryColor'] }};">
                                                        &bull; Undangan Pernikahan &bull;
                                                    </span>
                                                </div>
                                            @else
                                                <div class="h-px w-full opacity-70" style="background-color: {{ $resolvedPreviewTheme['accentColor'] }};"></div>
                                            @endif
                                        </div>

                                        <div class="pt-0.5">
                                            <span
                                                class="inline-block px-5 py-2 text-xs font-bold shadow-sm transition-all"
                                                style="background-color: {{ $resolvedPreviewTheme['buttonColor'] }}; color: {{ $resolvedPreviewTheme['buttonTextColor'] }}; border-radius: {{ $previewButtonRadius }}; font-family: '{{ $resolvedPreviewTheme['fontBody'] }}', sans-serif;"
                                            >
                                                Buka Undangan
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Dynamic Palette & Template Recommendation Card -->
                            <div class="rounded-2xl bg-white border border-primary/20 p-4 flex flex-col gap-3 shadow-sm">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <p class="text-[10px] font-bold uppercase tracking-wider text-primary">Rekomendasi Sesuai Warna</p>
                                        <h5 class="text-sm font-bold text-foreground mt-0.5">{{ $colorRecommendation['mood'] }}</h5>
                                    </div>
                                    <span class="px-2.5 py-1 rounded-full bg-primary/10 text-primary text-[10px] font-bold shrink-0">
                                        {{ $colorRecommendation['layout_label'] }}
                                    </span>
                                </div>

                                <p class="text-[11px] text-secondary leading-relaxed">
                                    {{ $colorRecommendation['reason'] }}
                                </p>

                                <!-- Harmonic Swatches + Recommended Attributes -->
                                <div class="rounded-xl bg-card-grey/35 border border-border p-3 flex flex-col gap-2.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5">
                                            @foreach ([
                                                'Primary' => $colorRecommendation['theme_config']['primaryColor'],
                                                'Secondary' => $colorRecommendation['theme_config']['secondaryColor'],
                                                'Accent' => $colorRecommendation['theme_config']['accentColor'],
                                                'Button' => $colorRecommendation['theme_config']['buttonColor'],
                                                'Btn Text' => $colorRecommendation['theme_config']['buttonTextColor'],
                                            ] as $recLabel => $recHex)
                                                <span
                                                    class="size-6 rounded-lg border border-black/10 shadow-sm"
                                                    style="background-color: {{ $recHex }};"
                                                    title="{{ $recLabel }}: {{ $recHex }}"
                                                ></span>
                                            @endforeach
                                        </div>
                                        <span class="text-[10px] font-mono text-secondary truncate">
                                            {{ $colorRecommendation['theme_config']['primaryColor'] }} &bull; {{ $colorRecommendation['theme_config']['accentColor'] }}
                                        </span>
                                    </div>

                                    <p class="text-[11px] text-secondary">
                                        Saran:
                                        <strong class="text-foreground">{{ $colorRecommendation['theme_config']['fontHeading'] }}</strong> /
                                        {{ $colorRecommendation['theme_config']['fontBody'] }} &bull;
                                        {{ $backgroundPatterns[$colorRecommendation['theme_config']['backgroundPattern']] ?? '' }} &bull;
                                        {{ $sectionDividers[$colorRecommendation['theme_config']['sectionDivider']] ?? '' }}
                                    </p>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-0.5">
                                        <button
                                            type="button"
                                            wire:click="applyColorHarmony"
                                            class="px-3 py-2 rounded-xl bg-white ring-1 ring-border hover:border-primary hover:text-primary text-[11px] font-bold text-foreground transition-colors cursor-pointer"
                                        >
                                            Terapkan Warna Harmoni
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="applyRecommendedTemplate"
                                            class="px-3 py-2 rounded-xl bg-primary hover:bg-primary-hover text-white text-[11px] font-bold transition-colors cursor-pointer shadow-sm"
                                        >
                                            Terapkan Paket Template
                                        </button>
                                    </div>
                                </div>

                                <!-- Curated Best Wedding Palettes Sorted by Similarity -->
                                <div class="flex flex-col gap-2">
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-secondary">Palet Terbaik (Urut Kemiripan Warna)</p>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        @foreach (array_slice($palettePresets, 0, 6) as $preset)
                                            <button
                                                type="button"
                                                wire:click="applyPalettePreset('{{ $preset['key'] }}')"
                                                class="flex items-center justify-between gap-2 px-2.5 py-2 rounded-xl border border-border bg-white hover:border-primary hover:bg-primary/5 text-left transition-all cursor-pointer"
                                            >
                                                <div class="flex items-center gap-2 min-w-0">
                                                    <div class="flex items-center -space-x-1 shrink-0">
                                                        <span class="size-3.5 rounded-full ring-1 ring-white" style="background-color: {{ $preset['theme_config']['primaryColor'] }};"></span>
                                                        <span class="size-3.5 rounded-full ring-1 ring-white" style="background-color: {{ $preset['theme_config']['secondaryColor'] }};"></span>
                                                        <span class="size-3.5 rounded-full ring-1 ring-white" style="background-color: {{ $preset['theme_config']['accentColor'] }};"></span>
                                                    </div>
                                                    <div class="min-w-0">
                                                        <p class="text-[11px] font-semibold text-foreground truncate">{{ $preset['name'] }}</p>
                                                        <p class="text-[9px] text-secondary truncate">{{ $preset['mood'] }}</p>
                                                    </div>
                                                </div>
                                                @if ($preset['is_close_match'])
                                                    <span class="px-1.5 py-0.5 rounded-full bg-success/10 text-success text-[9px] font-bold shrink-0">Cocok</span>
                                                @endif
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Footer Buttons matching Reference -->
                    <div class="grid grid-cols-2 gap-3 pt-2">
                        <button type="submit" class="w-full py-3.5 rounded-full bg-primary hover:bg-primary-hover text-white text-sm font-bold cursor-pointer transition-colors shadow-sm shadow-primary/20">
                            {{ $editingId ? 'Simpan Perubahan' : 'Simpan Template' }}
                        </button>
                        <button type="button" wire:click="closeFormModal" class="w-full py-3.5 rounded-full ring-1 ring-border bg-white text-sm font-semibold text-foreground hover:bg-muted cursor-pointer transition-colors">
                            Batal
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Live Dummy Data Preview Modal with Desktop/Mobile Toggle -->
    @if ($showPreviewModal && $previewingTemplate)
        <div class="fixed inset-0 bg-black/70 z-[100] flex items-center justify-center p-4 backdrop-blur-sm">
            <div class="bg-white rounded-3xl w-full max-w-5xl h-[90vh] overflow-hidden shadow-2xl flex flex-col">
                <div class="px-6 py-4 border-b border-border flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="font-bold text-lg text-foreground">Preview Dinamis: {{ $previewingTemplate->name }}</h3>
                        <p class="text-xs text-secondary">Menggunakan data dummy pernikahan &amp; konfigurasi tema terkunci.</p>
                    </div>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            wire:click="$set('previewViewport', 'mobile')"
                            class="px-4 py-1.5 rounded-full text-xs font-bold cursor-pointer {{ $previewViewport === 'mobile' ? 'bg-foreground text-white' : 'bg-muted text-secondary hover:text-foreground' }}"
                        >
                            Mobile (375px)
                        </button>
                        <button
                            type="button"
                            wire:click="$set('previewViewport', 'desktop')"
                            class="px-4 py-1.5 rounded-full text-xs font-bold cursor-pointer {{ $previewViewport === 'desktop' ? 'bg-foreground text-white' : 'bg-muted text-secondary hover:text-foreground' }}"
                        >
                            Desktop (Full)
                        </button>
                        <a
                            href="{{ route('admin.templates.preview', $previewingTemplate) }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="px-4 py-1.5 rounded-full ring-1 ring-border text-xs font-semibold text-foreground hover:bg-muted"
                        >
                            Tab Baru &rarr;
                        </a>
                        <button type="button" wire:click="closePreview" class="size-8 rounded-full hover:bg-muted flex items-center justify-center text-secondary cursor-pointer ml-1">
                            <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M18 6 6 18" />
                                <path d="m6 6 12 12" />
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="flex-1 bg-muted p-4 md:p-6 overflow-auto flex justify-center">
                    <iframe
                        src="{{ route('admin.templates.preview', $previewingTemplate) }}"
                        title="Preview {{ $previewingTemplate->name }}"
                        class="bg-white rounded-2xl border border-border shadow-xl h-full transition-all duration-300 {{ $previewViewport === 'mobile' ? 'w-[375px]' : 'w-full' }}"
                    ></iframe>
                </div>
            </div>
        </div>
    @endif

    <!-- Delete Confirmation Modal -->
    @if ($showDeleteModal && $deletingTemplate)
        <div class="fixed inset-0 bg-black/60 z-[100] flex items-center justify-center p-4 backdrop-blur-sm">
            <div class="bg-white rounded-3xl w-full max-w-sm overflow-hidden shadow-2xl p-6 text-center">
                <div class="size-14 rounded-full bg-error/10 text-error flex items-center justify-center mx-auto mb-4">
                    <svg class="size-7" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z" />
                        <path d="M12 9v4" />
                        <path d="M12 17h.01" />
                    </svg>
                </div>
                <h3 class="font-bold text-xl text-foreground">Hapus Template?</h3>
                <p class="text-sm text-secondary mt-2 leading-relaxed">
                    Template <strong class="text-foreground">{{ $deletingTemplate->name }}</strong> akan dihapus permanen. Tindakan ini ditolak bila sudah dipakai pada undangan user.
                </p>
                <div class="mt-6 flex flex-col gap-2.5">
                    <button type="button" wire:click="deleteTemplate" class="w-full py-3 rounded-full bg-error text-white text-sm font-bold hover:opacity-90 cursor-pointer">
                        Ya, Hapus Template
                    </button>
                    <button type="button" wire:click="closeDeleteModal" class="w-full py-3 rounded-full ring-1 ring-border text-sm font-medium text-foreground hover:bg-muted cursor-pointer">
                        Batal
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
