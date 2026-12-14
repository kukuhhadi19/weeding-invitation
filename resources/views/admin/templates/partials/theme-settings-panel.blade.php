<div class="flex items-start justify-between gap-2">
    <div>
        <h4 class="font-bold text-sm text-foreground">Pengaturan Tema Terkunci</h4>
        <p class="text-[11px] text-secondary mt-0.5 leading-relaxed">Atur palet, font, dan gaya tombol. Tersimpan sebagai JSON <code class="font-mono">theme_config</code>.</p>
    </div>
    <div class="inline-flex rounded-full bg-white p-0.5 border border-border shrink-0">
        @foreach (['visual' => 'Visual', 'json' => 'JSON'] as $modeKey => $modeLabel)
            <button
                type="button"
                wire:click="switchThemeMode('{{ $modeKey }}')"
                class="px-3 py-1 rounded-full text-[11px] font-bold transition-colors cursor-pointer {{ $themeEditorMode === $modeKey ? 'bg-foreground text-white' : 'text-secondary hover:text-foreground' }}"
            >
                {{ $modeLabel }}
            </button>
        @endforeach
    </div>
</div>

@if ($themeEditorMode === 'visual')
    @php
        $themeSelects = [
            'fontHeading' => [
                'label' => 'Font Heading',
                'options' => array_combine($fontHeadings, $fontHeadings),
                'span' => '',
            ],
            'fontBody' => [
                'label' => 'Font Body',
                'options' => array_combine($fontBodies, $fontBodies),
                'span' => '',
            ],
            'buttonStyle' => [
                'label' => 'Button Style',
                'options' => $buttonStyles,
                'span' => '',
            ],
            'backgroundPattern' => [
                'label' => 'Background Pattern',
                'options' => $backgroundPatterns,
                'span' => '',
            ],
            'sectionDivider' => [
                'label' => 'Section Divider',
                'options' => $sectionDividers,
                'span' => 'sm:col-span-2',
            ],
        ];
    @endphp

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
            @foreach ($themeSelects as $selectField => $selectMeta)
                <div class="flex flex-col gap-1 {{ $selectMeta['span'] }}">
                    <label class="text-[11px] font-medium text-secondary">{{ $selectMeta['label'] }}</label>
                    <select wire:model.live="themeConfig.{{ $selectField }}" class="w-full bg-white border border-border rounded-xl px-3 py-2 text-xs text-foreground">
                        @foreach ($selectMeta['options'] as $optionValue => $optionLabel)
                            <option value="{{ $optionValue }}">{{ $optionLabel }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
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
