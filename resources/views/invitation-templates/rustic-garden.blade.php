<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $template->name ?? 'Rustic Botanical Sage' }} — Pratinjau Undangan</title>
    @include('invitation-templates.partials.theme-head')
</head>
<body class="inv-body min-h-screen flex flex-col items-center">
    <main class="inv-canvas w-full max-w-md min-h-screen shadow-2xl flex flex-col overflow-hidden">
        <!-- Botanical Organic Garden Cover -->
        <header class="px-6 pt-12 pb-10 text-center relative" style="background-color: var(--inv-secondary);">
            <div class="mx-auto w-20 h-20 rounded-full flex items-center justify-center text-white text-xl inv-heading font-bold shadow-md mb-4" style="background-color: var(--inv-primary);">
                D &amp; R
            </div>
            <p class="text-[11px] uppercase tracking-[0.22em] font-semibold" style="color: var(--inv-primary);">
                Garden Wedding Celebration
            </p>
            <h1 class="inv-heading text-4xl font-bold mt-2 leading-tight" style="color: var(--inv-primary);">
                {{ $data['bride_name'] }} &amp; {{ $data['groom_name'] }}
            </h1>
            <p class="text-xs text-slate-600 mt-2">Minggu, 18 Oktober 2026 &bull; Jakarta</p>
            <div class="mt-5">
                <span class="inv-btn inline-block px-7 py-2.5 text-xs font-bold shadow-sm">
                    Lihat Rincian Acara
                </span>
            </div>
        </header>

        @include('invitation-templates.partials.body-sections')
    </main>
</body>
</html>
