<?php

use App\Models\Template;
use App\Services\SubscriptionLimitService;
use App\Services\TemplateCatalogService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Url]
    public string $category = 'all';

    #[Url]
    public string $tier = 'all';

    #[Url]
    public string $search = '';

    public bool $showPreviewModal = false;

    public ?int $previewingId = null;

    public string $previewViewport = 'desktop';

    public bool $showUpgradeModal = false;

    public string $upgradeReason = 'premium_required';

    public string $lockedTemplateName = '';

    public function setCategory(string $category): void
    {
        $this->category = trim($category) !== '' ? trim($category) : 'all';
    }

    public function setTier(string $tier): void
    {
        $this->tier = in_array($tier, ['all', 'free', 'premium'], true) ? $tier : 'all';
    }

    public function resetFilters(): void
    {
        $this->category = 'all';
        $this->tier = 'all';
        $this->search = '';
    }

    public function openPreview(int $templateId, string $viewport = 'desktop'): void
    {
        $template = app(TemplateCatalogService::class)->visibleQuery()->findOrFail($templateId);

        $this->previewingId = $template->id;
        $this->previewViewport = in_array($viewport, ['desktop', 'mobile'], true) ? $viewport : 'desktop';
        $this->showPreviewModal = true;
    }

    public function closePreview(): void
    {
        $this->showPreviewModal = false;
        $this->previewingId = null;
    }

    public function selectTemplate(int $templateId, TemplateCatalogService $catalogService): void
    {
        $template = $catalogService->visibleQuery()->findOrFail($templateId);
        $user = Auth::user();
        $state = $catalogService->getSelectionState($user, $template);

        if (! $state['can_select']) {
            $this->showPreviewModal = false;
            $this->previewingId = null;
            $this->upgradeReason = $state['lock_reason'] ?? 'premium_required';
            $this->lockedTemplateName = $template->name;
            $this->showUpgradeModal = true;

            return;
        }

        $this->redirect(route('invitations.create', ['template' => $template->slug]), navigate: true);
    }

    public function closeUpgradeModal(): void
    {
        $this->showUpgradeModal = false;
        $this->lockedTemplateName = '';
    }

    public function with(TemplateCatalogService $catalogService, SubscriptionLimitService $limitService): array
    {
        $user = Auth::user();
        $quota = $limitService->getQuotaSummary($user);
        $canUsePremium = $limitService->canUseTemplate($user, true);

        return [
            'templates' => $catalogService->getActiveTemplates($this->category, $this->tier, $this->search),
            'categories' => $catalogService->getActiveCategories(),
            'counts' => $catalogService->getCatalogCounts(),
            'quota' => $quota,
            'canUsePremium' => $canUsePremium,
            'previewTemplate' => $this->previewingId
                ? $catalogService->visibleQuery()->find($this->previewingId)
                : null,
        ];
    }
}; ?>

<div>
    <x-slot name="header">
        Katalog Template
    </x-slot>

    <x-slot name="subtitle">
        Pilih desain undangan pernikahan terbaik sesuai kategori dan paket langganan Anda.
    </x-slot>

    <div class="flex flex-col gap-6" @keydown.escape.window="$wire.closePreview(); $wire.closeUpgradeModal()">
        <!-- Hero & Tier Status Card -->
        <section class="bg-foreground rounded-3xl p-6 sm:p-8 flex flex-col lg:flex-row lg:items-center justify-between gap-6 relative overflow-hidden shadow-lg text-white">
            <div class="relative z-10 max-w-2xl">
                <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/20 text-xs font-semibold mb-3">
                    <span class="size-2 rounded-full {{ $canUsePremium ? 'bg-success' : 'bg-warning' }}"></span>
                    Paket {{ $quota['tier']->name }} &bull; {{ $canUsePremium ? 'Semua Template Terbuka' : 'Template Gratis Terbuka (Premium Terkunci)' }}
                </span>
                <h2 class="text-2xl sm:text-3xl font-bold leading-tight">
                    Koleksi Desain Undangan Digital Terkunci
                </h2>
                <p class="text-white/75 text-sm sm:text-base mt-2 leading-relaxed">
                    Pratinjau langsung tampilan Desktop (1440px) maupun Mobile (375px) sebelum memilih desain undangan Anda.
                </p>
            </div>

            <div class="relative z-10 flex flex-wrap items-center gap-3 shrink-0">
                <div class="px-4 py-2.5 rounded-2xl bg-white/10 border border-white/15 text-xs">
                    <p class="text-white/70">Total Template</p>
                    <p class="font-bold text-lg text-white leading-tight">{{ $counts['total'] }} Desain</p>
                </div>
                @if (! $canUsePremium)
                    <a
                        href="{{ route('subscription.index') }}"
                        wire:navigate
                        class="px-6 py-3 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-sm transition-colors shadow-lg shadow-primary/30"
                    >
                        Upgrade Akses Premium &rarr;
                    </a>
                @endif
            </div>

            <div class="hidden md:block absolute right-0 top-0 bottom-0 w-1/3 bg-gradient-to-l from-primary/20 to-transparent pointer-events-none"></div>
        </section>

        <!-- Filter Bar & Grid Section -->
        <section class="bg-white rounded-3xl border border-border p-5 sm:p-7 flex flex-col gap-6 shadow-sm">
            <!-- Top Filter: Tier Tags + Search -->
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <!-- Tag Gratis vs Premium -->
                <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Filter tier template">
                    @foreach ([
                        'all' => 'Semua (' . $counts['total'] . ')',
                        'free' => 'Gratis (' . $counts['free'] . ')',
                        'premium' => 'Premium (' . $counts['premium'] . ')',
                    ] as $tierKey => $tierLabel)
                        <button
                            type="button"
                            wire:click="setTier('{{ $tierKey }}')"
                            class="px-4 py-2 rounded-full text-xs font-bold transition-all cursor-pointer {{ $tier === $tierKey ? 'bg-primary text-white shadow-sm shadow-primary/30' : 'bg-muted text-secondary hover:text-foreground' }}"
                        >
                            {{ $tierLabel }}
                        </button>
                    @endforeach
                </div>

                <!-- Search Input -->
                <div class="flex items-center gap-2.5 w-full lg:w-80">
                    <div class="relative flex-1">
                        <svg class="size-4 text-secondary absolute left-3.5 top-1/2 -translate-y-1/2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="11" cy="11" r="8" />
                            <path d="m21 21-4.3-4.3" />
                        </svg>
                        <input
                            type="search"
                            wire:model.live.debounce.300ms="search"
                            placeholder="Cari nama atau kategori template..."
                            aria-label="Cari template"
                            class="w-full pl-10 pr-4 py-2.5 rounded-full border border-border bg-card-grey/40 focus:bg-white text-sm text-foreground placeholder:text-secondary outline-none focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all"
                        />
                    </div>
                    @if ($category !== 'all' || $tier !== 'all' || trim($search) !== '')
                        <button
                            type="button"
                            wire:click="resetFilters"
                            class="px-3.5 py-2.5 rounded-full ring-1 ring-border text-xs font-semibold text-secondary hover:text-foreground hover:bg-muted transition-colors cursor-pointer shrink-0"
                        >
                            Reset
                        </button>
                    @endif
                </div>
            </div>

            <!-- Horizontal Category Pills -->
            <div class="overflow-x-auto scrollbar-hide pb-1">
                <div class="flex items-center gap-2.5 min-w-max">
                    <button
                        type="button"
                        wire:click="setCategory('all')"
                        class="px-5 py-2 rounded-full text-xs sm:text-sm font-semibold transition-all cursor-pointer {{ $category === 'all' ? 'bg-foreground text-white shadow-sm' : 'bg-white border border-border text-secondary hover:border-primary hover:text-primary' }}"
                    >
                        Semua Kategori
                    </button>
                    @foreach ($categories as $cat)
                        <button
                            type="button"
                            wire:click="setCategory('{{ $cat->slug }}')"
                            class="px-5 py-2 rounded-full text-xs sm:text-sm font-semibold transition-all cursor-pointer {{ $category === $cat->slug || $category === (string) $cat->id ? 'bg-foreground text-white shadow-sm' : 'bg-white border border-border text-secondary hover:border-primary hover:text-primary' }}"
                        >
                            {{ $cat->name }}
                            <span class="ml-1 text-[11px] opacity-75">({{ $cat->templates_count }})</span>
                        </button>
                    @endforeach
                </div>
            </div>

            <!-- Grid Thumbnail Template -->
            @if ($templates->isEmpty())
                <div class="rounded-3xl border border-dashed border-border bg-card-grey/30 p-12 text-center flex flex-col items-center">
                    <div class="size-16 rounded-full bg-muted flex items-center justify-center text-secondary mb-4">
                        <svg class="size-7" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="11" cy="11" r="8" />
                            <path d="m21 21-4.3-4.3" />
                        </svg>
                    </div>
                    <h3 class="font-bold text-lg text-foreground">Template Tidak Ditemukan</h3>
                    <p class="text-sm text-secondary mt-1 max-w-md">
                        Belum ada template aktif yang sesuai dengan kombinasi filter kategori, tag, atau pencarian Anda.
                    </p>
                    <button
                        type="button"
                        wire:click="resetFilters"
                        class="mt-5 px-6 py-2.5 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-xs cursor-pointer transition-colors"
                    >
                        Tampilkan Semua Template
                    </button>
                </div>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
                    @foreach ($templates as $template)
                        @php
                            $cfg = $template->theme_config ?? [];
                            $pColor = $cfg['primaryColor'] ?? '#8B5E3C';
                            $sColor = $cfg['secondaryColor'] ?? '#F5E6D3';
                            $aColor = $cfg['accentColor'] ?? '#D4A574';
                            $isLocked = (bool) $template->is_premium && ! $canUsePremium;
                        @endphp

                        <article
                            wire:key="catalog-tpl-{{ $template->id }}"
                            class="group flex flex-col bg-white rounded-2xl border border-border overflow-hidden hover:border-primary/40 hover:shadow-xl hover:shadow-black/5 transition-all duration-300"
                        >
                            <!-- Thumbnail Cover -->
                            <div
                                wire:click="openPreview({{ $template->id }})"
                                class="relative aspect-[3/4] bg-muted overflow-hidden cursor-pointer border-b border-border"
                            >
                                @if ($template->thumbnailUrl())
                                    <img
                                        src="{{ $template->thumbnailUrl() }}"
                                        alt="Thumbnail {{ $template->name }}"
                                        class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                                    />
                                @else
                                    <!-- Dynamic Mockup Cover Thumbnail (mengacu #previewCard di create-edit-invitation.html) -->
                                    <div class="w-full h-full p-5 flex flex-col items-center justify-center text-center" style="background-color: {{ $sColor }};">
                                        <div class="w-full max-w-[190px] aspect-[4/5] rounded-2xl bg-white/95 border p-4 flex flex-col items-center justify-center shadow-md group-hover:scale-105 transition-transform duration-500" style="border-color: {{ $aColor }};">
                                            <p class="text-[9px] uppercase tracking-[0.22em] font-semibold" style="color: {{ $pColor }};">The Wedding Of</p>
                                            <p class="mt-2 text-lg font-bold leading-snug" style="color: {{ $pColor }}; font-family: '{{ $cfg['fontHeading'] ?? 'Playfair Display' }}', Georgia, serif;">
                                                Dina <span class="text-sm font-normal">&amp;</span> Raka
                                            </p>
                                            <div class="w-8 h-px my-2.5" style="background-color: {{ $aColor }};"></div>
                                            <p class="text-[10px] text-secondary">Sabtu, 24 Okt 2026</p>
                                            <span class="mt-3 px-3 py-1 rounded-full text-[9px] font-bold text-white" style="background-color: {{ $cfg['buttonColor'] ?? $pColor }};">
                                                Buka Undangan
                                            </span>
                                        </div>
                                    </div>
                                @endif

                                <!-- Top Badges -->
                                <div class="absolute top-3 left-3 right-3 flex items-center justify-between gap-2 z-10">
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-white/95 text-foreground shadow-sm truncate">
                                        {{ $template->category?->name ?? 'Umum' }}
                                    </span>

                                    @if ($template->is_premium)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-primary text-white shadow-sm shrink-0">
                                            @if ($isLocked)
                                                <svg class="size-3 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                                    <rect width="18" height="11" x="3" y="11" rx="2" ry="2" />
                                                    <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                                                </svg>
                                            @endif
                                            <span>Premium</span>
                                        </span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-white/95 text-success shadow-sm shrink-0">
                                            Gratis
                                        </span>
                                    @endif
                                </div>

                                <!-- Hover Live Preview Overlay -->
                                <div class="absolute inset-0 bg-black/45 opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center z-20">
                                    <span class="px-5 py-2.5 bg-white rounded-full font-bold text-xs text-foreground shadow-lg inline-flex items-center gap-1.5">
                                        <svg class="size-4 text-primary" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z" />
                                            <circle cx="12" cy="12" r="3" />
                                        </svg>
                                        Live Preview
                                    </span>
                                </div>
                            </div>

                            <!-- Metadata & Actions -->
                            <div class="p-4 sm:p-5 flex-1 flex flex-col gap-3">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <h3 class="font-bold text-base text-foreground truncate">{{ $template->name }}</h3>
                                        <p class="text-[11px] text-secondary mt-0.5 truncate">
                                            Font {{ $cfg['fontHeading'] ?? 'Playfair Display' }}
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-1 shrink-0 pt-1" title="Palet Warna Terkunci">
                                        <span class="size-3 rounded-full ring-1 ring-black/10" style="background-color: {{ $pColor }};"></span>
                                        <span class="size-3 rounded-full ring-1 ring-black/10" style="background-color: {{ $sColor }};"></span>
                                        <span class="size-3 rounded-full ring-1 ring-black/10" style="background-color: {{ $aColor }};"></span>
                                    </div>
                                </div>

                                <div class="mt-auto pt-3 border-t border-border flex items-center gap-2">
                                    <button
                                        type="button"
                                        wire:click="openPreview({{ $template->id }})"
                                        class="px-3.5 py-2 rounded-full ring-1 ring-border bg-white hover:bg-muted text-xs font-semibold text-foreground transition-colors cursor-pointer"
                                    >
                                        Pratinjau
                                    </button>
                                    <a
                                        href="{{ route('templates.preview', $template) }}"
                                        wire:navigate
                                        title="Buka halaman preview layar penuh"
                                        aria-label="Preview layar penuh {{ $template->name }}"
                                        class="size-8 rounded-full ring-1 ring-border bg-white hover:bg-muted flex items-center justify-center text-secondary hover:text-foreground transition-colors shrink-0"
                                    >
                                        <svg class="size-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M15 3h6v6" />
                                            <path d="M9 21H3v-6" />
                                            <path d="M21 3l-7 7" />
                                            <path d="M3 21l7-7" />
                                        </svg>
                                    </a>
                                    <button
                                        type="button"
                                        wire:click="selectTemplate({{ $template->id }})"
                                        class="flex-1 py-2 px-3 rounded-full font-bold text-xs text-center transition-colors cursor-pointer {{ $isLocked ? 'bg-foreground hover:bg-foreground/90 text-white' : 'bg-primary hover:bg-primary-hover text-white shadow-sm shadow-primary/25' }}"
                                    >
                                        Pilih Template
                                    </button>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    <!-- Full-Screen Live Viewport Preview Modal -->
    @if ($showPreviewModal && $previewTemplate)
        <div
            class="fixed inset-0 z-[100] bg-muted flex flex-col"
            role="dialog"
            aria-modal="true"
            aria-label="Live preview {{ $previewTemplate->name }}"
        >
            @include('templates.partials.viewport-preview-stage', [
                'previewTemplate' => $previewTemplate,
                'previewViewport' => $previewViewport,
                'canUsePremium' => $canUsePremium,
                'standalone' => false,
            ])
        </div>
    @endif

    <!-- Modal Upgrade Jika Template Premium Terkunci / Kuota Penuh -->
    @if ($showUpgradeModal)
        @include('templates.partials.upgrade-modal', [
            'upgradeReason' => $upgradeReason,
            'lockedTemplateName' => $lockedTemplateName,
            'quota' => $quota,
        ])
    @endif
</div>
