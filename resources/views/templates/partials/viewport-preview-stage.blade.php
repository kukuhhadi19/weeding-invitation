@php
    $cfg = $previewTemplate->theme_config ?? [];
    $pColor = $cfg['primaryColor'] ?? '#8B5E3C';
    $sColor = $cfg['secondaryColor'] ?? '#F5E6D3';
    $aColor = $cfg['accentColor'] ?? '#D4A574';
    $isTemplateLocked = (bool) $previewTemplate->is_premium && ! ($canUsePremium ?? false);
    $standalone = $standalone ?? false;
@endphp

<div class="flex flex-col {{ $standalone ? 'h-screen overflow-hidden' : 'w-full h-full' }} bg-muted text-foreground font-sans">
    <!-- Top Sticky Bar (Diadaptasi dari templates/create-edit-invitation.html) -->
    <header class="h-[70px] bg-white border-b border-border flex items-center justify-between px-4 sm:px-6 shrink-0 z-20 gap-3">
        <div class="flex items-center gap-3 min-w-0">
            @if ($standalone)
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
            @else
                <button
                    type="button"
                    wire:click="closePreview"
                    title="Kembali ke Katalog Template"
                    aria-label="Tutup pratinjau template"
                    class="size-10 flex items-center justify-center rounded-full hover:bg-muted transition-colors cursor-pointer text-secondary hover:text-foreground shrink-0"
                >
                    <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m12 19-7-7 7-7" />
                        <path d="M19 12H5" />
                    </svg>
                </button>
            @endif

            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="font-bold text-base sm:text-lg leading-tight truncate text-foreground">
                        {{ $previewTemplate->name }}
                    </h2>
                    @if ($previewTemplate->is_premium)
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-primary text-white shrink-0">
                            Premium
                        </span>
                    @else
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-success/15 text-success shrink-0">
                            Gratis
                        </span>
                    @endif
                </div>
                <p class="text-xs text-secondary truncate mt-0.5">
                    Kategori: {{ $previewTemplate->category?->name ?? 'Umum' }} &bull; Font: {{ $cfg['fontHeading'] ?? 'Playfair Display' }} (Terkunci)
                </p>
            </div>
        </div>

        <!-- Viewport Switcher + Action CTA -->
        <div class="flex items-center gap-2 sm:gap-3 shrink-0">
            <!-- Viewport Mode Toggle: 1440px Desktop, 768px Tablet, & 375px Mobile -->
            <div class="inline-flex items-center gap-1 p-1 rounded-full bg-muted border border-border" role="group" aria-label="Pilih ukuran viewport pratinjau">
                <button
                    type="button"
                    wire:click="$set('previewViewport', 'desktop')"
                    aria-pressed="{{ $previewViewport === 'desktop' ? 'true' : 'false' }}"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold transition-all cursor-pointer {{ $previewViewport === 'desktop' ? 'bg-white text-foreground shadow-sm' : 'text-secondary hover:text-foreground' }}"
                >
                    <svg class="size-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect width="20" height="14" x="2" y="3" rx="2" />
                        <line x1="8" x2="16" y1="21" y2="21" />
                        <line x1="12" x2="12" y1="17" y2="21" />
                    </svg>
                    <span class="hidden sm:inline">Desktop</span>
                    <span>1440px</span>
                </button>
                <button
                    type="button"
                    wire:click="$set('previewViewport', 'tablet')"
                    aria-pressed="{{ $previewViewport === 'tablet' ? 'true' : 'false' }}"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold transition-all cursor-pointer {{ $previewViewport === 'tablet' ? 'bg-white text-foreground shadow-sm' : 'text-secondary hover:text-foreground' }}"
                >
                    <svg class="size-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect width="16" height="20" x="4" y="2" rx="2" ry="2" />
                        <line x1="12" x2="12.01" y1="18" y2="18" />
                    </svg>
                    <span class="hidden sm:inline">Tablet</span>
                    <span>768px</span>
                </button>
                <button
                    type="button"
                    wire:click="$set('previewViewport', 'mobile')"
                    aria-pressed="{{ $previewViewport === 'mobile' ? 'true' : 'false' }}"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold transition-all cursor-pointer {{ $previewViewport === 'mobile' ? 'bg-white text-foreground shadow-sm' : 'text-secondary hover:text-foreground' }}"
                >
                    <svg class="size-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect width="14" height="20" x="5" y="2" rx="2" ry="2" />
                        <path d="M12 18h.01" />
                    </svg>
                    <span class="hidden sm:inline">Mobile</span>
                    <span>375px</span>
                </button>
            </div>

            @if (! $standalone)
                <a
                    href="{{ route('templates.preview', $previewTemplate) }}"
                    wire:navigate
                    class="hidden md:inline-flex items-center gap-1.5 px-4 py-2 rounded-full ring-1 ring-border text-xs font-semibold text-foreground hover:bg-muted transition-colors"
                >
                    <svg class="size-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M15 3h6v6" />
                        <path d="M9 21H3v-6" />
                        <path d="M21 3l-7 7" />
                        <path d="M3 21l7-7" />
                    </svg>
                    <span>Layar Penuh</span>
                </a>
            @endif

            <button
                type="button"
                wire:click="selectTemplate({{ $previewTemplate->id }})"
                class="inline-flex items-center gap-2 px-5 py-2 rounded-full font-bold text-xs sm:text-sm cursor-pointer transition-colors shadow-sm {{ $isTemplateLocked ? 'bg-foreground hover:bg-foreground/90 text-white' : 'bg-primary hover:bg-primary-hover text-white shadow-primary/30' }}"
            >
                @if ($isTemplateLocked)
                    <svg class="size-4 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect width="18" height="11" x="3" y="11" rx="2" ry="2" />
                        <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                    </svg>
                @else
                    <svg class="size-4 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 6 9 17l-5-5" />
                    </svg>
                @endif
                <span>Pilih Template</span>
            </button>
        </div>
    </header>

    <!-- Main Split Stage (Inspirasi panel Live Preview di templates/create-edit-invitation.html) -->
    <div class="flex-1 flex flex-col lg:flex-row overflow-hidden">
        <!-- Left Compact Spec Sidebar on Desktop -->
        <aside class="hidden lg:flex w-72 shrink-0 bg-white border-r border-border flex-col justify-between p-6 overflow-y-auto">
            <div class="space-y-5">
                <div class="p-4 rounded-2xl bg-card-grey/60 border border-border">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-secondary mb-2">Informasi Tema Terkunci</p>
                    <p class="text-sm font-bold text-foreground">{{ $previewTemplate->name }}</p>
                    <p class="text-xs text-secondary mt-1">
                        Konfigurasi warna, tipografi, dan gaya tombol dikunci oleh Studio Admin untuk menjaga harmoni desain.
                    </p>
                </div>

                <div class="space-y-3 text-xs">
                    <div class="flex items-center justify-between py-2 border-b border-border">
                        <span class="text-secondary">Kategori</span>
                        <span class="font-semibold text-foreground">{{ $previewTemplate->category?->name ?? 'Umum' }}</span>
                    </div>
                    <div class="flex items-center justify-between py-2 border-b border-border">
                        <span class="text-secondary">Akses Paket</span>
                        <span class="font-bold {{ $previewTemplate->is_premium ? 'text-primary' : 'text-success' }}">
                            {{ $previewTemplate->is_premium ? 'Premium (Basic+)' : 'Gratis (Semua Paket)' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between py-2 border-b border-border">
                        <span class="text-secondary">Font Judul</span>
                        <span class="font-semibold text-foreground">{{ $cfg['fontHeading'] ?? '-' }}</span>
                    </div>
                    <div class="flex items-center justify-between py-2 border-b border-border">
                        <span class="text-secondary">Font Isi</span>
                        <span class="font-semibold text-foreground">{{ $cfg['fontBody'] ?? '-' }}</span>
                    </div>
                    <div class="flex items-center justify-between py-2">
                        <span class="text-secondary">Palet Warna</span>
                        <div class="flex items-center gap-1.5">
                            <span class="size-4 rounded-full ring-1 ring-black/10" style="background-color: {{ $pColor }};" title="Primary {{ $pColor }}"></span>
                            <span class="size-4 rounded-full ring-1 ring-black/10" style="background-color: {{ $sColor }};" title="Secondary {{ $sColor }}"></span>
                            <span class="size-4 rounded-full ring-1 ring-black/10" style="background-color: {{ $aColor }};" title="Accent {{ $aColor }}"></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="pt-4 border-t border-border space-y-2.5">
                @if ($isTemplateLocked)
                    <div class="p-3 rounded-xl bg-warning/15 border border-warning/40 text-xs text-foreground">
                        Template ini memerlukan paket <strong>Basic</strong>, <strong>Premium</strong>, atau <strong>Enterprise</strong>.
                    </div>
                @endif
                <button
                    type="button"
                    wire:click="selectTemplate({{ $previewTemplate->id }})"
                    class="w-full py-3 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-sm transition-colors cursor-pointer shadow-sm shadow-primary/25"
                >
                    {{ $isTemplateLocked ? 'Upgrade & Pilih Template' : 'Pilih Template Ini' }}
                </button>
            </div>
        </aside>

        <!-- Right Live Viewport Canvas -->
        <section class="flex-1 flex flex-col overflow-hidden bg-card-grey">
            <div class="h-12 border-b border-border bg-white/90 backdrop-blur-sm px-4 sm:px-6 flex items-center justify-between shrink-0 text-xs">
                <div class="flex items-center gap-2 text-secondary font-medium">
                    <span class="size-2 rounded-full bg-success"></span>
                    <span>Live Preview &bull; {{ match ($previewViewport) { 'mobile' => 'Mode Mobile (375px)', 'tablet' => 'Mode Tablet (768px)', default => 'Mode Desktop (1440px)' } }}</span>
                </div>
                <span class="font-mono text-[11px] text-secondary hidden sm:inline">
                    {{ route('templates.render', $previewTemplate) }}
                </span>
            </div>

            <div class="flex-1 overflow-auto p-4 sm:p-8 flex justify-center items-start bg-[radial-gradient(#cbd5e1_1px,transparent_1px)] [background-size:18px_18px]">
                @if ($previewViewport === 'mobile')
                    <div
                        data-viewport-frame="mobile"
                        class="w-[375px] shrink-0 bg-white rounded-[2.25rem] shadow-2xl border-[6px] border-foreground/90 overflow-hidden transition-all duration-300"
                    >
                        <div class="h-6 bg-foreground/90 flex items-center justify-center">
                            <span class="w-16 h-1.5 rounded-full bg-white/25"></span>
                        </div>
                        <iframe
                            src="{{ route('templates.render', $previewTemplate) }}"
                            title="Pratinjau Mobile 375px {{ $previewTemplate->name }}"
                            class="w-[375px] max-w-full h-[680px] bg-white border-0 block"
                        ></iframe>
                    </div>
                @elseif ($previewViewport === 'tablet')
                    <div
                        data-viewport-frame="tablet"
                        class="w-[768px] shrink-0 bg-white rounded-[1.75rem] shadow-2xl border-[5px] border-foreground/85 overflow-hidden transition-all duration-300"
                    >
                        <div class="h-7 bg-muted border-b border-border px-4 flex items-center justify-between text-[10px] font-mono text-secondary">
                            <span>Tablet Viewport</span>
                            <span>768px</span>
                        </div>
                        <iframe
                            src="{{ route('templates.render', $previewTemplate) }}"
                            title="Pratinjau Tablet 768px {{ $previewTemplate->name }}"
                            class="w-[768px] max-w-full h-[720px] bg-white border-0 block"
                        ></iframe>
                    </div>
                @else
                    <div
                        data-viewport-frame="desktop"
                        class="w-[1440px] shrink-0 bg-white rounded-2xl shadow-2xl border border-border overflow-hidden transition-all duration-300"
                    >
                        <div class="h-9 bg-muted border-b border-border px-4 flex items-center justify-between">
                            <div class="flex items-center gap-1.5">
                                <span class="size-2.5 rounded-full bg-error/70"></span>
                                <span class="size-2.5 rounded-full bg-warning"></span>
                                <span class="size-2.5 rounded-full bg-success/80"></span>
                            </div>
                            <span class="text-[11px] font-mono text-secondary">undanganku.id/contoh-undangan &bull; 1440px</span>
                            <span class="text-[10px] font-semibold text-secondary">Desktop</span>
                        </div>
                        <iframe
                            src="{{ route('templates.render', $previewTemplate) }}"
                            title="Pratinjau Desktop 1440px {{ $previewTemplate->name }}"
                            class="w-[1440px] h-[760px] bg-white border-0 block"
                        ></iframe>
                    </div>
                @endif
            </div>
        </section>
    </div>
</div>
