@php
    $divider = $resolvedTheme['sectionDivider'] ?? 'wave';
    $isPublic = (bool) ($isPublicView ?? false);
    $hasWatermark = (bool) ($showWatermark ?? false);
@endphp

<div id="invitation-content" class="px-5 sm:px-8 md:px-10 py-8 sm:py-10 flex flex-col gap-8 sm:gap-10">
    <!-- Decorative Section Divider -->
    @if ($divider === 'wave')
        <div class="flex items-center justify-center gap-3">
            <span class="h-px flex-1" style="background-color: var(--inv-accent);"></span>
            <svg class="size-6 shrink-0" style="color: var(--inv-primary);" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
                <path d="M2 12c2.5-4 5.5-4 8 0s5.5 4 8 0 4-2 4-2" />
            </svg>
            <span class="h-px flex-1" style="background-color: var(--inv-accent);"></span>
        </div>
    @elseif ($divider === 'curve')
        <div class="h-2 w-24 mx-auto rounded-full" style="background-color: var(--inv-accent);"></div>
    @elseif ($divider === 'arch')
        <div class="flex justify-center">
            <span class="px-4 py-1 text-[10px] font-bold uppercase tracking-[0.25em] rounded-full border" style="border-color: var(--inv-accent); color: var(--inv-primary); background-color: var(--inv-secondary);">
                &bull; Undangan Pernikahan &bull;
            </span>
        </div>
    @else
        <div class="h-px w-full" style="background-color: var(--inv-secondary);"></div>
    @endif

    <!-- Greeting & Quote -->
    <section class="text-center space-y-3">
        <p class="text-xs uppercase tracking-[0.2em] font-semibold" style="color: var(--inv-primary);">
            Kepada Yth. {{ $data['guest_name'] }}
        </p>
        <p class="text-sm leading-relaxed text-slate-600 italic">
            "{{ $data['quote'] }}"
        </p>
    </section>

    <!-- Couple Profiles -->
    <section class="rounded-2xl p-5 sm:p-8 text-center border" style="background-color: var(--inv-secondary); border-color: var(--inv-accent);">
        <div class="grid grid-cols-1 md:grid-cols-[1fr_auto_1fr] items-center gap-4 md:gap-6">
            <div>
                <h2 class="inv-heading text-2xl sm:text-3xl font-bold" style="color: var(--inv-primary);">{{ $data['bride_name'] }}</h2>
                <p class="text-xs sm:text-sm text-slate-600 mt-1">{{ $data['bride_parents'] }}</p>
            </div>
            <div class="inv-heading text-xl sm:text-2xl font-semibold" style="color: var(--inv-accent);">&amp;</div>
            <div>
                <h2 class="inv-heading text-2xl sm:text-3xl font-bold" style="color: var(--inv-primary);">{{ $data['groom_name'] }}</h2>
                <p class="text-xs sm:text-sm text-slate-600 mt-1">{{ $data['groom_parents'] }}</p>
            </div>
        </div>
    </section>

    <!-- Countdown Hari-H -->
    @if (! empty($data['countdown']))
        <x-invitation.countdown :countdown="$data['countdown']" />
    @endif

    <!-- Dual Events (Akad & Resepsi) -->
    <section class="space-y-4">
        <h3 class="inv-heading text-xl sm:text-2xl font-bold text-center" style="color: var(--inv-primary);">Rangkaian Acara</h3>
        <div class="grid grid-cols-1 {{ count($data['events']) > 1 ? 'md:grid-cols-2' : '' }} gap-4">
            @foreach ($data['events'] as $event)
                <div class="rounded-2xl bg-white p-5 border shadow-sm space-y-2" style="border-color: var(--inv-secondary);">
                    <p class="text-xs font-bold uppercase tracking-wider" style="color: var(--inv-primary);">{{ $event['title'] }}</p>
                    <p class="text-sm font-semibold text-slate-900">{{ $event['date'] }}</p>
                    <p class="text-xs text-slate-600">Pukul {{ $event['time'] }}</p>
                    <p class="text-xs font-medium text-slate-800 pt-1">{{ $event['venue'] }}</p>
                    @if (filled($event['address'] ?? null))
                        <p class="text-xs text-slate-500">{{ $event['address'] }}</p>
                    @endif

                    @if (filled($event['maps_embed_url'] ?? null))
                        <div class="pt-2">
                            <div class="rounded-xl overflow-hidden border" style="border-color: var(--inv-secondary);">
                                <iframe
                                    src="{{ $event['maps_embed_url'] }}"
                                    title="Peta Lokasi {{ $event['title'] }}"
                                    class="w-full h-44 border-0 block"
                                    loading="lazy"
                                    referrerpolicy="no-referrer-when-downgrade"
                                ></iframe>
                            </div>
                        </div>
                    @endif

                    <div class="pt-2">
                        @if (filled($event['maps_external_url'] ?? null))
                            <a
                                href="{{ $event['maps_external_url'] }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inv-btn inline-flex items-center justify-center px-4 py-2 text-xs font-semibold"
                            >
                                Buka Peta Lokasi
                            </a>
                        @else
                            <span class="inv-btn inline-flex items-center justify-center px-4 py-2 text-xs font-semibold">
                                Buka Peta Lokasi
                            </span>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    <!-- Love Story Timeline -->
    @if (! empty($data['love_story']))
        <section class="space-y-4">
            <h3 class="inv-heading text-xl font-bold text-center" style="color: var(--inv-primary);">Kisah Cinta</h3>
            <div class="relative pl-5 space-y-3 border-l-2" style="border-color: var(--inv-accent);">
                @foreach ($data['love_story'] as $story)
                    <div class="relative rounded-2xl p-4 bg-white border shadow-sm space-y-1" style="border-color: var(--inv-secondary);">
                        <span
                            class="size-3 rounded-full absolute -left-[27px] top-5 ring-4 ring-white"
                            style="background-color: var(--inv-primary);"
                            aria-hidden="true"
                        ></span>
                        <p class="text-[11px] font-bold uppercase tracking-wider" style="color: var(--inv-accent);">
                            {{ $story['date_label'] ?? ($story['year'] ?? '') }}
                        </p>
                        <h4 class="font-bold text-sm text-slate-900">{{ $story['title'] }}</h4>
                        <p class="text-xs text-slate-600 leading-relaxed">{{ $story['story'] }}</p>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <!-- Galeri Foto Pre-Wedding -->
    <x-invitation.gallery :photos="$data['gallery'] ?? []" />

    <!-- Digital Gift Cards -->
    <x-invitation.digital-gift :accounts="$data['gift_info'] ?? []" />

    <!-- Wall of Wishes Placeholder / Preview -->
    <section class="space-y-3 pb-4">
        <h3 class="inv-heading text-xl sm:text-2xl font-bold text-center" style="color: var(--inv-primary);">Ucapan &amp; Doa</h3>
        @if ($isPublic)
            <div class="rounded-2xl bg-white p-5 border text-center text-xs sm:text-sm text-slate-600" style="border-color: var(--inv-secondary);">
                Buku tamu &amp; ucapan doa dari para tamu undangan akan tersedia segera.
            </div>
        @else
            <div class="space-y-2.5">
                @foreach ($data['wishes'] as $wish)
                    <div class="rounded-xl bg-white p-3.5 border text-xs space-y-1" style="border-color: var(--inv-secondary);">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-slate-900">{{ $wish['name'] }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold" style="background-color: var(--inv-secondary); color: var(--inv-primary);">{{ $wish['attendance'] }}</span>
                        </div>
                        <p class="text-slate-600 leading-relaxed">{{ $wish['message'] }}</p>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <footer class="pt-4 border-t text-center text-[11px] text-slate-500 space-y-1" style="border-color: var(--inv-secondary);">
        <p>{{ $data['bride_name'] }} &amp; {{ $data['groom_name'] }}</p>
        @if (! $isPublic)
            <p class="text-slate-400">Preview Tema Terkunci ({{ $template->name ?? 'Template' }})</p>
        @elseif ($hasWatermark)
            <p class="font-medium" style="color: var(--inv-primary);">
                Dibuat dengan NikahDigital
            </p>
        @endif
    </footer>
</div>

@if (($musicEnabled ?? false) && filled($musicUrl ?? null))
    <x-invitation.music-player :music-url="$musicUrl" />
@endif
