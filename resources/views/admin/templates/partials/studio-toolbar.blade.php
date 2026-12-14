<div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4">
    <div>
        <p class="text-[11px] font-bold uppercase tracking-wider text-secondary">Template Studio</p>
        <h2 class="text-2xl font-bold text-foreground mt-1">
            Kelola Katalog &amp; Tema Terkunci
        </h2>
        <p class="text-sm text-secondary mt-1 max-w-2xl">
            Setiap template mengunci warna, tipografi, dan gaya tombol melalui JSON <code class="font-mono text-foreground">theme_config</code> sehingga hasil desain tetap konsisten di halaman publik.
        </p>
    </div>

    <button
        type="button"
        wire:click="openCreateModal"
        class="shrink-0 inline-flex items-center justify-center gap-2 px-6 py-3 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-sm transition-colors shadow-sm shadow-primary/20 cursor-pointer"
    >
        <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M5 12h14" />
            <path d="M12 5v14" />
        </svg>
        Template Baru
    </button>
</div>

<!-- Filter Bar -->
<div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4 pt-2 border-t border-border">
    <div class="flex flex-wrap items-center gap-2">
        @foreach ([
            'all' => 'Semua (' . $totalCount . ')',
            'active' => 'Aktif (' . $activeCount . ')',
            'inactive' => 'Nonaktif',
        ] as $key => $label)
            <button
                type="button"
                wire:click="setStatus('{{ $key }}')"
                class="px-4 py-2 rounded-full text-xs sm:text-sm font-medium transition-all cursor-pointer {{ $status === $key ? 'bg-foreground text-white shadow-sm' : 'bg-muted/70 text-secondary hover:text-foreground' }}"
            >
                {{ $label }}
            </button>
        @endforeach

        <span class="hidden sm:inline-block h-5 w-px bg-border mx-1"></span>

        @foreach ([
            'all' => 'Semua Tier',
            'free' => 'Gratis',
            'premium' => 'Premium (' . $premiumCount . ')',
        ] as $key => $label)
            <button
                type="button"
                wire:click="setTier('{{ $key }}')"
                class="px-4 py-2 rounded-full text-xs sm:text-sm font-medium transition-all cursor-pointer {{ $tier === $key ? 'bg-primary text-white shadow-sm' : 'bg-white border border-border text-secondary hover:border-primary hover:text-primary' }}"
            >
                {{ $label }}
            </button>
        @endforeach
    </div>

    <div class="flex flex-col sm:flex-row gap-3 w-full xl:w-auto">
        <select
            wire:model.live="categoryFilter"
            class="px-4 py-2.5 bg-muted/50 border border-border rounded-full text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
        >
            <option value="all">Semua Kategori</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}">{{ $category->name }}</option>
            @endforeach
        </select>

        <input
            type="search"
            wire:model.live.debounce.250ms="search"
            placeholder="Cari nama, slug, atau layout..."
            class="w-full sm:w-64 px-4 py-2.5 bg-muted/50 border border-border rounded-full text-sm text-foreground placeholder:text-secondary outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
        />
    </div>
</div>
