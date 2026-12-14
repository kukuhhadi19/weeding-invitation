@php
    $cfg = $resolvedTheme ?? [];
    $primaryColor = $cfg['primaryColor'] ?? '#8B5E3C';
    $secondaryColor = $cfg['secondaryColor'] ?? '#F5E6D3';
    $accentColor = $cfg['accentColor'] ?? '#D4A574';
    $fontHeading = $cfg['fontHeading'] ?? 'Playfair Display';
    $fontBody = $cfg['fontBody'] ?? 'Lexend Deca';
@endphp

<div class="rounded-2xl bg-white border border-border p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-sm">
    <div class="space-y-1">
        <div class="flex items-center gap-2 flex-wrap">
            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-foreground text-white">Tema Terkunci</span>
            <span class="text-sm font-bold text-foreground">{{ $template->name }}</span>
            @if ($template->category)
                <span class="text-xs text-secondary">&bull; {{ $template->category->name }}</span>
            @endif
        </div>
        <p class="text-xs text-secondary">
            Palet warna dan tipografi (<strong class="text-foreground">{{ $fontHeading }}</strong> / <strong class="text-foreground">{{ $fontBody }}</strong>) dikunci dari template untuk menjaga harmoni desain dan tidak dapat di-override.
        </p>
    </div>

    <div class="flex items-center gap-2 shrink-0" aria-label="Palet warna terkunci">
        <span class="size-6 rounded-full ring-1 ring-black/15 shadow-sm" style="background-color: {{ $primaryColor }};" title="Primary {{ $primaryColor }}"></span>
        <span class="size-6 rounded-full ring-1 ring-black/15 shadow-sm" style="background-color: {{ $secondaryColor }};" title="Secondary {{ $secondaryColor }}"></span>
        <span class="size-6 rounded-full ring-1 ring-black/15 shadow-sm" style="background-color: {{ $accentColor }};" title="Accent {{ $accentColor }}"></span>
    </div>
</div>
