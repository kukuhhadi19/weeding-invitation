@php
    $cfg = $template->theme_config ?? [];
    $pColor = $cfg['primaryColor'] ?? '#8B5E3C';
    $sColor = $cfg['secondaryColor'] ?? '#F5E6D3';
    $aColor = $cfg['accentColor'] ?? '#D4A574';
@endphp

<article wire:key="template-card-{{ $template->id }}" class="rounded-2xl border border-border bg-white overflow-hidden flex flex-col hover:border-primary/40 hover:shadow-lg hover:shadow-black/5 transition-all">
    <!-- Preview Cover Area -->
    <div class="relative aspect-[16/10] bg-muted overflow-hidden border-b border-border">
        @if ($template->thumbnailUrl())
            <img src="{{ $template->thumbnailUrl() }}" alt="{{ $template->name }}" class="w-full h-full object-cover">
        @else
            <div class="w-full h-full p-5 flex flex-col items-center justify-center text-center" style="background-color: {{ $sColor }};">
                <div class="px-5 py-4 rounded-2xl bg-white/90 border shadow-sm max-w-[210px] w-full" style="border-color: {{ $aColor }};">
                    <p class="text-[9px] uppercase tracking-[0.22em] font-semibold" style="color: {{ $pColor }};">Locked Theme</p>
                    <p class="mt-1 font-bold text-base truncate" style="color: {{ $pColor }}; font-family: '{{ $cfg['fontHeading'] ?? 'Playfair Display' }}', serif;">
                        Dina &amp; Raka
                    </p>
                    <p class="text-[10px] text-secondary mt-1 truncate">{{ $cfg['fontHeading'] ?? 'Playfair Display' }}</p>
                </div>
            </div>
        @endif

        <div class="absolute top-3 left-3 flex items-center gap-1.5 flex-wrap">
            <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-white/95 text-foreground shadow-sm">
                {{ $template->category?->name ?? 'Tanpa Kategori' }}
            </span>
            <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider {{ $template->is_premium ? 'bg-primary text-white' : 'bg-white/95 text-success' }} shadow-sm">
                {{ $template->is_premium ? 'Premium' : 'Gratis' }}
            </span>
        </div>

        <span class="absolute top-3 right-3 px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider {{ $template->is_active ? 'bg-success/90 text-white' : 'bg-foreground/80 text-white' }}">
            {{ $template->is_active ? 'Aktif' : 'Nonaktif' }}
        </span>
    </div>

    <!-- Card Metadata -->
    <div class="p-5 flex-1 flex flex-col gap-3">
        <div>
            <h3 class="font-bold text-lg text-foreground truncate">{{ $template->name }}</h3>
            <p class="text-xs font-mono text-secondary mt-0.5 truncate">
                {{ $template->slug }} &bull; <span class="text-foreground/70">{{ $template->template_key }}</span>
            </p>
        </div>

        <div class="flex items-center justify-between gap-2 rounded-xl bg-card-grey/50 border border-border px-3 py-2 text-xs">
            <span class="text-secondary truncate">{{ $layouts[$template->blade_path]['label'] ?? $template->blade_path }}</span>
            <div class="flex items-center gap-1 shrink-0" title="Palet Warna Terkunci">
                <span class="size-3.5 rounded-full ring-1 ring-black/10" style="background-color: {{ $pColor }};"></span>
                <span class="size-3.5 rounded-full ring-1 ring-black/10" style="background-color: {{ $sColor }};"></span>
                <span class="size-3.5 rounded-full ring-1 ring-black/10" style="background-color: {{ $aColor }};"></span>
            </div>
        </div>

        <p class="text-[11px] text-secondary truncate">
            Font: <span class="font-semibold text-foreground">{{ $cfg['fontHeading'] ?? '-' }}</span> / {{ $cfg['fontBody'] ?? '-' }} &bull; Tombol: {{ $cfg['buttonStyle'] ?? 'rounded' }}
        </p>

        <!-- Card Actions -->
        <div class="mt-auto pt-3 border-t border-border flex flex-wrap items-center gap-1.5">
            <button
                type="button"
                wire:click="openPreview({{ $template->id }})"
                class="px-3.5 py-1.5 rounded-xl bg-primary/10 text-primary text-xs font-bold hover:bg-primary/20 transition-colors cursor-pointer"
            >
                Preview
            </button>
            <button
                type="button"
                wire:click="openEditModal({{ $template->id }})"
                class="px-3 py-1.5 rounded-xl bg-white ring-1 ring-border text-xs font-semibold text-foreground hover:bg-muted transition-colors cursor-pointer"
            >
                Edit
            </button>
            <button
                type="button"
                wire:click="toggleStatus({{ $template->id }})"
                class="px-3 py-1.5 rounded-xl bg-white ring-1 ring-border text-xs font-semibold text-foreground hover:bg-muted transition-colors cursor-pointer"
            >
                {{ $template->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
            </button>
            <button
                type="button"
                wire:click="confirmDelete({{ $template->id }})"
                class="px-3 py-1.5 rounded-xl bg-error/10 text-xs font-semibold text-error hover:bg-error/20 transition-colors cursor-pointer ml-auto"
            >
                Hapus
            </button>
        </div>
    </div>
</article>
