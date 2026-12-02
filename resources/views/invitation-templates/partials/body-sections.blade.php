@php
    $divider = $resolvedTheme['sectionDivider'] ?? 'wave';
@endphp

<div class="px-6 py-8 flex flex-col gap-8">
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
    <section class="rounded-2xl p-5 text-center space-y-4 border" style="background-color: var(--inv-secondary); border-color: var(--inv-accent);">
        <div>
            <h2 class="inv-heading text-2xl font-bold" style="color: var(--inv-primary);">{{ $data['bride_name'] }}</h2>
            <p class="text-xs text-slate-600 mt-1">{{ $data['bride_parents'] }}</p>
        </div>
        <div class="inv-heading text-xl font-semibold" style="color: var(--inv-accent);">&amp;</div>
        <div>
            <h2 class="inv-heading text-2xl font-bold" style="color: var(--inv-primary);">{{ $data['groom_name'] }}</h2>
            <p class="text-xs text-slate-600 mt-1">{{ $data['groom_parents'] }}</p>
        </div>
    </section>

    <!-- Dual Events (Akad & Resepsi) -->
    <section class="space-y-4">
        <h3 class="inv-heading text-xl font-bold text-center" style="color: var(--inv-primary);">Rangkaian Acara</h3>
        <div class="space-y-3">
            @foreach ($data['events'] as $event)
                <div class="rounded-2xl bg-white p-5 border shadow-sm space-y-2" style="border-color: var(--inv-secondary);">
                    <p class="text-xs font-bold uppercase tracking-wider" style="color: var(--inv-primary);">{{ $event['title'] }}</p>
                    <p class="text-sm font-semibold text-slate-900">{{ $event['date'] }}</p>
                    <p class="text-xs text-slate-600">Pukul {{ $event['time'] }}</p>
                    <p class="text-xs font-medium text-slate-800 pt-1">{{ $event['venue'] }}</p>
                    <p class="text-xs text-slate-500">{{ $event['address'] }}</p>
                    <div class="pt-2">
                        <span class="inv-btn inline-flex items-center justify-center px-4 py-2 text-xs font-semibold">
                            Buka Peta Lokasi
                        </span>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    <!-- Love Story -->
    <section class="space-y-3">
        <h3 class="inv-heading text-xl font-bold text-center" style="color: var(--inv-primary);">Kisah Cinta</h3>
        <div class="space-y-2.5">
            @foreach ($data['love_story'] as $story)
                <div class="rounded-xl p-4 border-l-4 bg-white shadow-sm" style="border-left-color: var(--inv-primary);">
                    <span class="text-[11px] font-bold uppercase tracking-wider" style="color: var(--inv-accent);">{{ $story['year'] }}</span>
                    <h4 class="font-bold text-sm text-slate-900">{{ $story['title'] }}</h4>
                    <p class="text-xs text-slate-600 mt-1">{{ $story['story'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    <!-- Digital Gift -->
    <section class="rounded-2xl p-5 text-center space-y-3 border" style="background-color: var(--inv-secondary); border-color: var(--inv-accent);">
        <h3 class="inv-heading text-lg font-bold" style="color: var(--inv-primary);">Hadiah Digital</h3>
        <div class="grid grid-cols-1 gap-2 text-left">
            @foreach ($data['gift_info'] as $gift)
                <div class="bg-white rounded-xl p-3 flex items-center justify-between gap-2 text-xs">
                    <div>
                        <p class="font-bold text-slate-900">{{ $gift['provider'] }}</p>
                        <p class="text-slate-600">{{ $gift['account_number'] }} &bull; {{ $gift['account_name'] }}</p>
                    </div>
                    <span class="inv-btn px-3 py-1.5 text-[11px] font-semibold shrink-0">Salin</span>
                </div>
            @endforeach
        </div>
    </section>

    <!-- Sample Wall of Wishes -->
    <section class="space-y-3 pb-4">
        <h3 class="inv-heading text-xl font-bold text-center" style="color: var(--inv-primary);">Ucapan &amp; Doa</h3>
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
    </section>

    <footer class="pt-4 border-t text-center text-[11px] text-slate-400" style="border-color: var(--inv-secondary);">
        Undangan Digital Pernikahan &bull; Preview Tema Terkunci ({{ $template->name ?? 'Template' }})
    </footer>
</div>
