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
