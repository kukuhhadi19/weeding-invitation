<?php

use App\Services\InvitationDraftService;
use App\Services\SubscriptionLimitService;
use App\Services\TemplateCatalogService;
use App\Services\ThemeConfigService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.fullscreen')] #[Title('Buat Undangan Baru — NikahDigital')] class extends Component
{
    public ?\App\Models\Template $template = null;

    public bool $isBlocked = false;

    public string $blockReason = 'premium_required';

    public string $groom_name = 'Raka Pratama';

    public string $groom_nickname = 'Raka';

    public string $groom_parents = 'Putra dari Bpk. Hendra Wijaya & Ibu Siti Aminah';

    public string $bride_name = 'Dina Lestari';

    public string $bride_nickname = 'Dina';

    public string $bride_parents = 'Putri dari Bpk. Agus Santoso & Ibu Dewi Kurnia';

    public string $couple_story_intro = 'Dan di antara tanda-tanda kebesaran-Nya ialah Dia menciptakan pasangan-pasangan untukmu agar kamu cenderung dan merasa tenteram kepadanya.';

    public string $slug = '';

    public ?string $errorBanner = null;

    public string $previewMode = 'desktop';

    public function mount(Request $request, TemplateCatalogService $catalogService): void
    {
        $slug = trim((string) $request->query('template', ''));
        $templateQuery = $catalogService->visibleQuery();

        if ($slug !== '') {
            $template = (clone $templateQuery)->where('slug', $slug)->first();

            if (! $template) {
                $this->redirect(route('templates.index'), navigate: true);

                return;
            }
        } else {
            $template = (clone $templateQuery)->where('is_premium', false)->ordered()->first()
                ?? (clone $templateQuery)->ordered()->first();

            if (! $template) {
                $this->redirect(route('templates.index'), navigate: true);

                return;
            }
        }

        $this->template = $template;

        $state = $catalogService->getSelectionState(Auth::user(), $template);
        if (! $state['can_select']) {
            $this->isBlocked = true;
            $this->blockReason = $state['lock_reason'] ?? 'premium_required';
        }
    }

    public function saveNewDraft(InvitationDraftService $draftService): void
    {
        $this->resetValidation();
        $this->errorBanner = null;

        if (! $this->template) {
            $this->redirect(route('templates.index'), navigate: true);

            return;
        }

        try {
            $invitation = $draftService->createDraft(Auth::user(), $this->template, [
                'groom_name' => $this->groom_name,
                'groom_nickname' => $this->groom_nickname,
                'groom_parents' => $this->groom_parents,
                'bride_name' => $this->bride_name,
                'bride_nickname' => $this->bride_nickname,
                'bride_parents' => $this->bride_parents,
                'couple_story_intro' => $this->couple_story_intro,
                'slug' => $this->slug,
            ]);
        } catch (AuthorizationException $exception) {
            $this->errorBanner = $exception->getMessage();

            return;
        }

        $this->redirect(route('invitations.edit', $invitation), navigate: true);
    }

    public function with(SubscriptionLimitService $limitService, ThemeConfigService $themeService): array
    {
        $user = Auth::user();
        $quota = $limitService->getQuotaSummary($user);
        $resolvedTheme = $this->template
            ? $themeService->resolveForRender($this->template->theme_config)
            : $themeService->defaultConfig();

        return [
            'quota' => $quota,
            'resolvedTheme' => $resolvedTheme,
            'cssDeclaration' => $themeService->cssVariablesDeclaration($resolvedTheme),
        ];
    }
}; ?>

<div class="min-h-screen flex flex-col bg-muted text-foreground font-sans">
    @if ($template)
        @php
            $buttonRadiusClass = match ($resolvedTheme['buttonStyle'] ?? 'rounded') {
                'square' => 'rounded-md',
                'pill' => 'rounded-full',
                default => 'rounded-xl',
            };
        @endphp

        <!-- Top Sticky Bar (Diadaptasi dari templates/create-edit-invitation.html) -->
        <header class="h-[70px] bg-white border-b border-border flex items-center justify-between px-4 sm:px-6 shrink-0 sticky top-0 z-30 gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <a
                    href="{{ route('templates.index') }}"
                    wire:navigate
                    title="Kembali ke Katalog Template"
                    aria-label="Kembali ke Katalog Template"
                    class="size-10 flex items-center justify-center rounded-full hover:bg-muted transition-colors text-secondary hover:text-foreground shrink-0"
                >
                    <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m12 19-7-7 7-7" />
                        <path d="M19 12H5" />
                    </svg>
                </a>

                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <h1 class="font-bold text-base sm:text-lg leading-tight truncate text-foreground">Buat Undangan Baru</h1>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider {{ $template->is_premium ? 'bg-primary text-white' : 'bg-success/15 text-success' }} shrink-0">
                            {{ $template->is_premium ? 'Premium' : 'Gratis' }}
                        </span>
                    </div>
                    <p class="text-xs text-secondary truncate mt-0.5">
                        Template: <strong class="text-foreground">{{ $template->name }}</strong>
                        &bull; Kuota {{ $quota['is_unlimited'] ? 'Unlimited' : $quota['used'] . '/' . $quota['limit'] }}
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                <a
                    href="{{ route('templates.index') }}"
                    wire:navigate
                    class="hidden sm:inline-flex items-center gap-1.5 px-4 py-2 rounded-full ring-1 ring-border text-xs font-semibold text-foreground hover:bg-muted transition-colors"
                >
                    Ganti Template
                </a>

                @if (! $isBlocked)
                    <button
                        type="button"
                        wire:click="saveNewDraft"
                        wire:loading.attr="disabled"
                        class="px-5 py-2.5 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-xs sm:text-sm cursor-pointer transition-colors shadow-sm shadow-primary/30 inline-flex items-center gap-2 disabled:opacity-60"
                    >
                        <span wire:loading.remove wire:target="saveNewDraft">Simpan Draft &amp; Lanjut Edit</span>
                        <span wire:loading wire:target="saveNewDraft">Menyimpan...</span>
                    </button>
                @else
                    <a
                        href="{{ route('subscription.index') }}"
                        wire:navigate
                        class="px-5 py-2.5 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-xs sm:text-sm transition-colors shadow-sm shadow-primary/30"
                    >
                        Upgrade Paket
                    </a>
                @endif
            </div>
        </header>

        @if ($isBlocked)
            <main class="flex-1 flex items-center justify-center p-6 bg-card-grey">
                <div class="bg-white rounded-3xl border border-border shadow-xl max-w-lg w-full p-7 sm:p-8 text-center space-y-5">
                    <div class="size-14 rounded-2xl {{ $blockReason === 'quota_reached' ? 'bg-error/10 text-error' : 'bg-primary/10 text-primary' }} flex items-center justify-center mx-auto">
                        <svg class="size-7" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect width="18" height="11" x="3" y="11" rx="2" ry="2" />
                            <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                        </svg>
                    </div>

                    <div class="space-y-2">
                        <h2 class="text-xl font-bold text-foreground">
                            {{ $blockReason === 'quota_reached' ? 'Kuota Undangan Penuh' : 'Template Premium Terkunci' }}
                        </h2>
                        @if ($blockReason === 'quota_reached')
                            <p class="text-sm text-secondary leading-relaxed">
                                Paket <strong>{{ $quota['tier']->name ?? 'Free' }}</strong> Anda sudah mencapai batas maksimal <strong>{{ $quota['limit'] ?? 1 }} undangan aktif</strong>. Upgrade paket Anda untuk membuat undangan baru.
                            </p>
                        @else
                            <p class="text-sm text-secondary leading-relaxed">
                                Template <strong class="text-foreground">{{ $template->name }}</strong> berlabel <strong>Premium</strong> dan memerlukan paket minimal <strong>Basic</strong>. Paket Anda saat ini: <strong>{{ $quota['tier']->name ?? 'Free' }}</strong>.
                            </p>
                        @endif
                    </div>

                    <div class="flex flex-col sm:flex-row gap-3 pt-2">
                        <a
                            href="{{ route('templates.index') }}"
                            wire:navigate
                            class="flex-1 py-2.5 px-5 rounded-full ring-1 ring-border text-sm font-semibold text-foreground hover:bg-muted transition-colors"
                        >
                            Kembali ke Katalog
                        </a>
                        <a
                            href="{{ route('subscription.index') }}"
                            wire:navigate
                            class="flex-1 py-2.5 px-5 rounded-full bg-primary hover:bg-primary-hover text-white text-sm font-bold transition-colors shadow-sm shadow-primary/30"
                        >
                            Upgrade Paket &rarr;
                        </a>
                    </div>
                </div>
            </main>
        @else
            <!-- Split-Screen Wizard Step 1 (Diadaptasi dari templates/create-edit-invitation.html) -->
            <div class="flex-1 flex flex-col lg:flex-row lg:h-[calc(100vh-70px)] overflow-hidden">
                <!-- Left Form Column -->
                <form wire:submit="saveNewDraft" class="w-full lg:w-[54%] bg-card-grey lg:border-r border-border overflow-y-auto p-5 sm:p-8 space-y-6">
                    @if ($errorBanner)
                        <div class="rounded-2xl bg-error/10 border border-error/30 p-4 text-sm text-foreground flex items-center justify-between gap-3">
                            <span>{{ $errorBanner }}</span>
                            <a href="{{ route('subscription.index') }}" wire:navigate class="font-bold text-primary hover:underline shrink-0">Upgrade Paket &rarr;</a>
                        </div>
                    @endif

                    @include('invitations.partials.locked-theme-card', [
                        'template' => $template,
                        'resolvedTheme' => $resolvedTheme,
                    ])

                    @include('invitations.partials.couple-fields-form', [
                        'canUseCustomSlug' => (bool) ($quota['custom_slug'] ?? false),
                        'tierName' => $quota['tier']->name ?? 'Free',
                        'slug' => $slug,
                    ])

                    <div class="flex items-center justify-end gap-3 pt-2 pb-4">
                        <a
                            href="{{ route('templates.index') }}"
                            wire:navigate
                            class="px-5 py-2.5 rounded-full ring-1 ring-border bg-white text-sm font-semibold text-foreground hover:bg-muted transition-colors"
                        >
                            Batal
                        </a>
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            class="px-6 py-2.5 rounded-full bg-primary hover:bg-primary-hover text-white text-sm font-bold cursor-pointer transition-colors shadow-sm shadow-primary/30"
                        >
                            Simpan Draft &amp; Lanjut Edit
                        </button>
                    </div>
                </form>

                <!-- Right Live Preview Column dengan Injeksi CSS Custom Properties -->
                <section class="w-full lg:w-[46%] flex flex-col bg-card-grey overflow-hidden border-t lg:border-t-0 border-border">
                    <div class="h-14 border-b border-border bg-white/90 px-5 sm:px-6 flex items-center justify-between shrink-0 gap-3">
                        <span class="font-bold text-sm text-foreground flex items-center gap-2">
                            <span class="size-2 rounded-full bg-success"></span>
                            Live Preview (Tema Terkunci)
                        </span>

                        <div class="inline-flex items-center gap-1 p-1 rounded-full bg-muted border border-border">
                            <button
                                type="button"
                                wire:click="$set('previewMode', 'desktop')"
                                class="px-3 py-1 rounded-full text-xs font-semibold transition-all cursor-pointer {{ $previewMode === 'desktop' ? 'bg-white text-foreground shadow-sm' : 'text-secondary hover:text-foreground' }}"
                            >
                                Desktop
                            </button>
                            <button
                                type="button"
                                wire:click="$set('previewMode', 'mobile')"
                                class="px-3 py-1 rounded-full text-xs font-semibold transition-all cursor-pointer {{ $previewMode === 'mobile' ? 'bg-white text-foreground shadow-sm' : 'text-secondary hover:text-foreground' }}"
                            >
                                Mobile 375px
                            </button>
                        </div>
                    </div>

                    <div class="flex-1 overflow-y-auto p-5 sm:p-8 flex justify-center items-start bg-[radial-gradient(#cbd5e1_1px,transparent_1px)] [background-size:18px_18px]">
                        <div
                            id="previewCard"
                            class="{{ $previewMode === 'mobile' ? 'w-[375px]' : 'w-full max-w-[520px]' }} shrink-0 bg-white shadow-2xl rounded-2xl overflow-hidden border border-border transition-all duration-300"
                            style="{{ $cssDeclaration }}"
                        >
                            <div class="px-6 pt-10 pb-8 text-center" style="background-color: var(--color-secondary);">
                                <div class="rounded-2xl bg-white/90 border p-6 space-y-3" style="border-color: var(--color-accent);">
                                    <p class="text-[11px] font-semibold uppercase tracking-[0.25em]" style="color: var(--color-primary);">
                                        The Wedding Of
                                    </p>
                                    <h3 class="text-3xl font-bold leading-snug" style="color: var(--color-primary); font-family: var(--font-heading);">
                                        {{ filled($bride_nickname) ? $bride_nickname : $bride_name }}
                                        <span class="font-normal" style="color: var(--color-accent);">&amp;</span>
                                        {{ filled($groom_nickname) ? $groom_nickname : $groom_name }}
                                    </h3>
                                    <div class="pt-2">
                                        <span
                                            class="inline-block px-5 py-2 text-xs font-bold {{ $buttonRadiusClass }}"
                                            style="background-color: var(--color-button); color: var(--color-button-text);"
                                        >
                                            Buka Undangan
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="p-6 text-center space-y-5" style="font-family: var(--font-body);">
                                @if (filled($couple_story_intro))
                                    <p class="text-xs leading-relaxed text-secondary italic">
                                        &ldquo;{{ $couple_story_intro }}&rdquo;
                                    </p>
                                @endif

                                <div class="rounded-2xl p-5 border space-y-3" style="background-color: var(--color-secondary); border-color: var(--color-accent);">
                                    <div>
                                        <p class="text-base font-bold" style="color: var(--color-primary); font-family: var(--font-heading);">{{ $bride_name ?: 'Nama Mempelai Wanita' }}</p>
                                        <p class="text-[11px] text-secondary mt-0.5">{{ $bride_parents ?: 'Putri dari Keluarga Mempelai Wanita' }}</p>
                                    </div>
                                    <div class="text-sm font-semibold" style="color: var(--color-accent);">&amp;</div>
                                    <div>
                                        <p class="text-base font-bold" style="color: var(--color-primary); font-family: var(--font-heading);">{{ $groom_name ?: 'Nama Mempelai Pria' }}</p>
                                        <p class="text-[11px] text-secondary mt-0.5">{{ $groom_parents ?: 'Putra dari Keluarga Mempelai Pria' }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        @endif
    @endif
</div>
