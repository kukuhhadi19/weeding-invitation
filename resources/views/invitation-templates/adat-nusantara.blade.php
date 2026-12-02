<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $template->name ?? 'Kirana Adat Nusantara' }} — Pratinjau Undangan</title>
    @include('invitation-templates.partials.theme-head')
</head>
<body class="inv-body min-h-screen flex flex-col items-center">
    <main class="inv-canvas w-full max-w-md min-h-screen shadow-2xl flex flex-col overflow-hidden">
        <!-- Nusantara Arch Crest Cover -->
        <header class="px-6 pt-10 pb-8 text-center" style="background-color: var(--inv-primary); color: var(--inv-secondary);">
            <div class="inv-divider-arch border-2 px-5 pt-10 pb-8 bg-black/15 space-y-3" style="border-color: var(--inv-accent);">
                <p class="text-[11px] uppercase tracking-[0.25em]" style="color: var(--inv-accent);">
                    Pawiwahan Ageng
                </p>
                <h1 class="inv-heading text-4xl font-bold text-white leading-snug">
                    {{ $data['bride_name'] }} <br>
                    <span class="text-2xl font-normal" style="color: var(--inv-accent);">&amp;</span> <br>
                    {{ $data['groom_name'] }}
                </h1>
                <p class="text-xs opacity-90 pt-1">Jakarta Selatan &bull; 18 Oktober 2026</p>
                <div class="pt-3">
                    <span class="inv-btn inline-block px-6 py-2.5 text-xs font-bold border" style="border-color: var(--inv-accent);">
                        Buka Undangan Adat
                    </span>
                </div>
            </div>
        </header>

        @include('invitation-templates.partials.body-sections')
    </main>
</body>
</html>
