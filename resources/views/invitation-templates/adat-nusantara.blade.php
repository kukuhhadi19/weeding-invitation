<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $pageTitle ?? (($template->name ?? 'Kirana Adat Nusantara').' — Pratinjau Undangan') }}</title>
    @include('invitation-templates.partials.theme-head')
</head>
<body class="inv-body min-h-screen flex flex-col items-center overflow-x-hidden">
    <main class="inv-canvas w-full md:max-w-2xl lg:max-w-5xl md:my-8 md:rounded-3xl min-h-screen shadow-2xl flex flex-col overflow-hidden">
        <!-- Nusantara Arch Crest Cover -->
        <header class="px-6 sm:px-10 pt-10 pb-8 text-center" style="background-color: var(--inv-primary); color: var(--inv-secondary);">
            <div class="inv-divider-arch border-2 px-5 sm:px-10 pt-10 pb-8 bg-black/15 space-y-3 max-w-2xl mx-auto" style="border-color: var(--inv-accent);">
                <p class="text-[11px] uppercase tracking-[0.25em]" style="color: var(--inv-accent);">
                    Pawiwahan Ageng
                </p>
                <h1 class="inv-heading text-3xl sm:text-4xl lg:text-5xl font-bold text-white leading-snug">
                    {{ $data['bride_name'] }} <br>
                    <span class="text-2xl font-normal" style="color: var(--inv-accent);">&amp;</span> <br>
                    {{ $data['groom_name'] }}
                </h1>
                <p class="text-xs sm:text-sm opacity-90 pt-1">{{ $data['primary_event_location'] ?? 'Jakarta Selatan' }} &bull; {{ $data['primary_event_date'] ?? '18 Oktober 2026' }}</p>
                <div class="pt-3">
                    <button type="button" data-open-invitation class="inv-btn inline-block px-6 py-2.5 text-xs font-bold border cursor-pointer" style="border-color: var(--inv-accent);">
                        Buka Undangan Adat
                    </button>
                </div>
            </div>
        </header>

        @include('invitation-templates.partials.body-sections')
    </main>
</body>
</html>
