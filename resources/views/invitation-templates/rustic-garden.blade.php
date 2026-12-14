<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $pageTitle ?? (($template->name ?? 'Rustic Botanical Sage').' — Pratinjau Undangan') }}</title>
    @include('invitation-templates.partials.theme-head')
</head>
<body class="inv-body min-h-screen flex flex-col items-center overflow-x-hidden">
    <main class="inv-canvas w-full md:max-w-2xl lg:max-w-5xl md:my-8 md:rounded-3xl min-h-screen shadow-2xl flex flex-col overflow-hidden">
        <!-- Botanical Organic Garden Cover -->
        <header class="px-6 sm:px-10 pt-12 pb-10 text-center relative" style="background-color: var(--inv-secondary);">
            @php
                $brideInitial = mb_strtoupper(mb_substr((string) ($data['bride_nickname'] ?? $data['bride_name'] ?? 'D'), 0, 1));
                $groomInitial = mb_strtoupper(mb_substr((string) ($data['groom_nickname'] ?? $data['groom_name'] ?? 'R'), 0, 1));
            @endphp
            <div class="mx-auto w-20 h-20 rounded-full flex items-center justify-center text-white text-xl inv-heading font-bold shadow-md mb-4" style="background-color: var(--inv-primary);">
                {{ $brideInitial }} &amp; {{ $groomInitial }}
            </div>
            <p class="text-[11px] uppercase tracking-[0.22em] font-semibold" style="color: var(--inv-primary);">
                Garden Wedding Celebration
            </p>
            <h1 class="inv-heading text-3xl sm:text-4xl lg:text-5xl font-bold mt-2 leading-tight" style="color: var(--inv-primary);">
                {{ $data['bride_name'] }} &amp; {{ $data['groom_name'] }}
            </h1>
            <p class="text-xs sm:text-sm text-slate-600 mt-2">{{ $data['primary_event_date'] ?? 'Minggu, 18 Oktober 2026' }} &bull; {{ $data['primary_event_location'] ?? 'Jakarta' }}</p>
            <div class="mt-5">
                <button type="button" data-open-invitation class="inv-btn inline-block px-7 py-2.5 text-xs font-bold shadow-sm cursor-pointer">
                    Lihat Rincian Acara
                </button>
            </div>
        </header>

        @include('invitation-templates.partials.body-sections')
    </main>
</body>
</html>
