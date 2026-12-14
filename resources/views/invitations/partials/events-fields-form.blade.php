@php
    $eventSections = [
        \App\Models\Event::TYPE_AKAD => [
            'heading' => 'Akad Nikah / Pemberkatan',
            'subtitle' => 'Jadwal prosesi sakral pengucapan janji pernikahan.',
            'short' => 'Akad',
            'titlePlaceholder' => 'Contoh: Akad Nikah / Pemberkatan',
            'venuePlaceholder' => 'Contoh: Masjid Agung Al-Azhar',
        ],
        \App\Models\Event::TYPE_RESEPSI => [
            'heading' => 'Resepsi Pernikahan',
            'subtitle' => 'Jadwal ramah tamah & perayaan bersama tamu undangan.',
            'short' => 'Resepsi',
            'titlePlaceholder' => 'Contoh: Resepsi Pernikahan',
            'venuePlaceholder' => 'Contoh: Balai Kartini Grand Ballroom',
        ],
    ];
    $eventService = app(\App\Services\InvitationEventService::class);
@endphp

<div class="space-y-6">
    @error('events')
        <div class="rounded-2xl bg-error/10 border border-error/30 px-4 py-3 text-xs sm:text-sm font-medium text-error">
            {{ $message }}
        </div>
    @enderror

    @foreach ($eventSections as $type => $meta)
        @php
            $row = $events[$type] ?? ['is_active' => true, 'maps_embed_url' => ''];
            $isActive = (bool) ($row['is_active'] ?? false);
            $rawMaps = (string) ($row['maps_embed_url'] ?? '');
            $parsedMaps = $rawMaps !== '' ? $eventService->parseMapsLocation($rawMaps) : null;
        @endphp

        <section
            wire:key="event-card-{{ $type }}"
            class="bg-white rounded-2xl border border-border p-5 sm:p-6 shadow-sm space-y-5"
        >
            <div class="flex items-start justify-between gap-4 pb-4 border-b border-border">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="size-10 rounded-xl bg-primary/10 flex items-center justify-center text-primary shrink-0">
                        @if ($type === \App\Models\Event::TYPE_AKAD)
                            <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect width="18" height="18" x="3" y="4" rx="2" ry="2" />
                                <line x1="16" x2="16" y1="2" y2="6" />
                                <line x1="8" x2="8" y1="2" y2="6" />
                                <line x1="3" x2="21" y1="10" y2="10" />
                            </svg>
                        @else
                            <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z" />
                                <circle cx="12" cy="10" r="3" />
                            </svg>
                        @endif
                    </div>
                    <div class="min-w-0">
                        <h2 class="font-bold text-base sm:text-lg text-foreground">{{ $meta['heading'] }}</h2>
                        <p class="text-xs text-secondary">{{ $meta['subtitle'] }}</p>
                    </div>
                </div>

                <!-- Toggle Aktif / Nonaktif Acara -->
                <label class="inline-flex items-center gap-2 cursor-pointer shrink-0 pt-1">
                    <input
                        id="events_{{ $type }}_is_active"
                        type="checkbox"
                        wire:model.live="events.{{ $type }}.is_active"
                        class="rounded border-border text-primary focus:ring-primary/30"
                    />
                    <span class="text-xs font-semibold {{ $isActive ? 'text-primary' : 'text-secondary' }}">
                        {{ $isActive ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </label>
            </div>

            @if (! $isActive)
                <div class="rounded-xl bg-card-grey/60 border border-dashed border-border p-4 text-xs text-secondary">
                    Acara <strong class="text-foreground">{{ $meta['short'] }}</strong> sedang dinonaktifkan dan tidak akan ditampilkan pada undangan maupun perhitungan countdown.
                </div>
            @else
                <div class="space-y-4">
                    <div>
                        <label for="events_{{ $type }}_title" class="block text-xs font-semibold text-foreground mb-1.5">
                            Judul Acara <span class="text-error">*</span>
                        </label>
                        <input
                            id="events_{{ $type }}_title"
                            type="text"
                            wire:model.live.debounce.300ms="events.{{ $type }}.title"
                            placeholder="{{ $meta['titlePlaceholder'] }}"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all"
                        />
                        @error("events.{$type}.title")
                            <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="events_{{ $type }}_event_date" class="block text-xs font-semibold text-foreground mb-1.5">
                                Tanggal Acara <span class="text-error">*</span>
                            </label>
                            <input
                                id="events_{{ $type }}_event_date"
                                type="date"
                                wire:model.live="events.{{ $type }}.event_date"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all"
                            />
                            @error("events.{$type}.event_date")
                                <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="events_{{ $type }}_start_time" class="block text-xs font-semibold text-foreground mb-1.5">
                                Jam Mulai <span class="text-error">*</span>
                            </label>
                            <input
                                id="events_{{ $type }}_start_time"
                                type="time"
                                wire:model.live="events.{{ $type }}.start_time"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all"
                            />
                            @error("events.{$type}.start_time")
                                <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="events_{{ $type }}_end_time" class="block text-xs font-semibold text-foreground mb-1.5">
                                Jam Selesai <span class="text-secondary font-normal">(Opsional)</span>
                            </label>
                            <input
                                id="events_{{ $type }}_end_time"
                                type="time"
                                wire:model.live="events.{{ $type }}.end_time"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all"
                            />
                            @error("events.{$type}.end_time")
                                <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div>
                        <label for="events_{{ $type }}_venue_name" class="block text-xs font-semibold text-foreground mb-1.5">
                            Nama Gedung / Lokasi <span class="text-error">*</span>
                        </label>
                        <input
                            id="events_{{ $type }}_venue_name"
                            type="text"
                            wire:model.live.debounce.300ms="events.{{ $type }}.venue_name"
                            placeholder="{{ $meta['venuePlaceholder'] }}"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all"
                        />
                        @error("events.{$type}.venue_name")
                            <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="events_{{ $type }}_venue_address" class="block text-xs font-semibold text-foreground mb-1.5">
                            Alamat Lengkap <span class="text-error">*</span>
                        </label>
                        <textarea
                            id="events_{{ $type }}_venue_address"
                            rows="2"
                            wire:model.live.debounce.300ms="events.{{ $type }}.venue_address"
                            placeholder="Contoh: Jl. Sisingamangaraja No. 1, Kebayoran Baru, Jakarta Selatan"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all resize-none"
                        ></textarea>
                        @error("events.{$type}.venue_address")
                            <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <label for="events_{{ $type }}_maps_embed_url" class="block text-xs font-semibold text-foreground">
                                Google Maps (URL Embed, Iframe, atau Koordinat)
                            </label>
                            @if ($parsedMaps && $parsedMaps['is_valid'])
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-success/15 text-success">
                                    Peta Siap Tampil
                                </span>
                            @endif
                        </div>
                        <input
                            id="events_{{ $type }}_maps_embed_url"
                            type="text"
                            wire:model.live.debounce.300ms="events.{{ $type }}.maps_embed_url"
                            placeholder="-6.2088, 106.8456 atau https://www.google.com/maps/embed?pb=..."
                            class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-xs font-mono transition-all"
                        />
                        <p class="text-[11px] text-secondary mt-1.5">
                            Mendukung koordinat (<code class="font-mono">lat, lng</code>), link Google Maps (<code class="font-mono">https://maps.google.com/...</code>), atau tempel tag <code class="font-mono">&lt;iframe&gt;</code> dari menu <strong>Embed a map</strong> Google Maps.
                        </p>
                        @error("events.{$type}.maps_embed_url")
                            <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            @endif
        </section>
    @endforeach

    <div class="flex justify-end pt-1">
        <button
            type="button"
            wire:click="saveEvents"
            wire:loading.attr="disabled"
            class="px-6 py-2.5 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-sm cursor-pointer transition-colors shadow-sm shadow-primary/30 disabled:opacity-60"
        >
            <span wire:loading.remove wire:target="saveEvents">Simpan Jadwal Acara</span>
            <span wire:loading wire:target="saveEvents">Menyimpan Jadwal...</span>
        </button>
    </div>
</div>
