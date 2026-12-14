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

    <!-- 3 Swatch Boxes -->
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

    <!-- Font, Layout & Surface Info Boxes -->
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

    <!-- Visual Sample Card (with Pattern CSS, Section Divider, Layout cue, and Google Fonts) -->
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
