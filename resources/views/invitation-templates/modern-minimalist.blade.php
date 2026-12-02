<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $template->name ?? 'Modern Minimalist' }} — Pratinjau Undangan</title>
    @include('invitation-templates.partials.theme-head')
</head>
<body class="inv-body min-h-screen flex flex-col items-center">
    <main class="inv-canvas w-full max-w-md min-h-screen shadow-2xl flex flex-col overflow-hidden">
        <!-- Editorial Modern Header -->
        <header class="px-6 pt-12 pb-10 text-left text-white relative" style="background-color: var(--inv-primary);">
            <span class="inline-block px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-[0.2em] mb-4" style="background-color: rgba(255,255,255,0.16);">
                Save The Date &bull; 18.10.26
            </span>
            <h1 class="inv-heading text-4xl font-extrabold leading-tight">
                {{ $data['bride_name'] }} <br>
                <span style="color: var(--inv-secondary);">&amp; {{ $data['groom_name'] }}</span>
            </h1>
            <p class="text-xs text-white/80 mt-3 leading-relaxed">
                Dengan memohon rahmat dan ridho Tuhan Yang Maha Esa, kami mengundang Anda hadir di hari bahagia kami.
            </p>
            <div class="mt-6">
                <span class="inline-block px-6 py-2.5 text-xs font-bold shadow-sm" style="background-color: var(--inv-secondary); color: var(--inv-primary); border-radius: var(--inv-btn-radius);">
                    Konfirmasi Kehadiran
                </span>
            </div>
        </header>

        @include('invitation-templates.partials.body-sections')
    </main>
</body>
</html>
