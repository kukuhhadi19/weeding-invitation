<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $pageTitle ?? (($template->name ?? 'Classic Floral Ivory').' — Pratinjau Undangan') }}</title>
    @include('invitation-templates.partials.theme-head')
</head>
<body class="inv-body min-h-screen flex flex-col items-center overflow-x-hidden">
    <main class="inv-canvas w-full md:max-w-2xl lg:max-w-5xl md:my-8 md:rounded-3xl min-h-screen shadow-2xl flex flex-col overflow-hidden">
        <!-- Classic Symmetric Hero Banner -->
        <header class="px-6 sm:px-10 pt-12 pb-10 text-center relative" style="background-color: var(--inv-secondary);">
            <div class="border-2 p-6 sm:p-10 rounded-2xl bg-white/85 backdrop-blur-sm space-y-3 max-w-2xl mx-auto" style="border-color: var(--inv-accent);">
                <p class="text-[11px] uppercase tracking-[0.28em] font-semibold" style="color: var(--inv-primary);">
                    The Wedding Of
                </p>
                <h1 class="inv-heading text-3xl sm:text-4xl lg:text-5xl font-bold leading-tight" style="color: var(--inv-primary);">
                    {{ $data['bride_name'] }} <br>
                    <span class="text-2xl font-normal" style="color: var(--inv-accent);">&amp;</span> <br>
                    {{ $data['groom_name'] }}
                </h1>
                <p class="text-xs sm:text-sm font-medium text-slate-600 pt-1">
                    {{ $data['primary_event_date'] ?? 'Minggu, 18 Oktober 2026' }}
                </p>
                <div class="pt-3">
                    <button type="button" data-open-invitation class="inv-btn inline-block px-6 py-2.5 text-xs font-bold tracking-wide shadow-sm cursor-pointer">
                        Buka Undangan
                    </button>
                </div>
            </div>
        </header>

        @include('invitation-templates.partials.body-sections')
    </main>
</body>
</html>
