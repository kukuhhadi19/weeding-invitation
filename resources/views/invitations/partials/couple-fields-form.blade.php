<!-- Section 1: Data Mempelai Pria -->
<section class="bg-white rounded-2xl border border-border p-5 sm:p-6 shadow-sm space-y-5">
    <div class="flex items-center gap-3 pb-4 border-b border-border">
        <div class="size-10 rounded-xl bg-primary/10 flex items-center justify-center text-primary shrink-0">
            <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2" />
                <circle cx="12" cy="7" r="4" />
            </svg>
        </div>
        <div>
            <h2 class="font-bold text-base sm:text-lg text-foreground">Data Mempelai Pria</h2>
            <p class="text-xs text-secondary">Lengkapi nama lengkap, nama panggilan untuk cover, dan keterangan orang tua.</p>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label for="groom_name" class="block text-xs font-semibold text-foreground mb-1.5">
                Nama Lengkap Pria <span class="text-error">*</span>
            </label>
            <input
                id="groom_name"
                type="text"
                wire:model.live.debounce.300ms="groom_name"
                placeholder="Contoh: Raka Pratama, S.Kom"
                class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all"
            />
            @error('groom_name')
                <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="groom_nickname" class="block text-xs font-semibold text-foreground mb-1.5">
                Nama Panggilan Pria
            </label>
            <input
                id="groom_nickname"
                type="text"
                wire:model.live.debounce.300ms="groom_nickname"
                placeholder="Contoh: Raka"
                class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all"
            />
            @error('groom_nickname')
                <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <div>
        <label for="groom_parents" class="block text-xs font-semibold text-foreground mb-1.5">
            Keterangan Orang Tua Pria
        </label>
        <input
            id="groom_parents"
            type="text"
            wire:model.live.debounce.300ms="groom_parents"
            placeholder="Contoh: Putra dari Bpk. Hendra Wijaya &amp; Ibu Siti Aminah"
            class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all"
        />
        @error('groom_parents')
            <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
        @enderror
    </div>
</section>

<!-- Section 2: Data Mempelai Wanita -->
<section class="bg-white rounded-2xl border border-border p-5 sm:p-6 shadow-sm space-y-5">
    <div class="flex items-center gap-3 pb-4 border-b border-border">
        <div class="size-10 rounded-xl bg-primary/10 flex items-center justify-center text-primary shrink-0">
            <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z" />
            </svg>
        </div>
        <div>
            <h2 class="font-bold text-base sm:text-lg text-foreground">Data Mempelai Wanita</h2>
            <p class="text-xs text-secondary">Nama dan profil mempelai wanita yang ditampilkan pada undangan.</p>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label for="bride_name" class="block text-xs font-semibold text-foreground mb-1.5">
                Nama Lengkap Wanita <span class="text-error">*</span>
            </label>
            <input
                id="bride_name"
                type="text"
                wire:model.live.debounce.300ms="bride_name"
                placeholder="Contoh: Dina Lestari, S.Ds"
                class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all"
            />
            @error('bride_name')
                <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="bride_nickname" class="block text-xs font-semibold text-foreground mb-1.5">
                Nama Panggilan Wanita
            </label>
            <input
                id="bride_nickname"
                type="text"
                wire:model.live.debounce.300ms="bride_nickname"
                placeholder="Contoh: Dina"
                class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all"
            />
            @error('bride_nickname')
                <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <div>
        <label for="bride_parents" class="block text-xs font-semibold text-foreground mb-1.5">
            Keterangan Orang Tua Wanita
        </label>
        <input
            id="bride_parents"
            type="text"
            wire:model.live.debounce.300ms="bride_parents"
            placeholder="Contoh: Putri dari Bpk. Agus Santoso &amp; Ibu Dewi Kurnia"
            class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all"
        />
        @error('bride_parents')
            <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
        @enderror
    </div>
</section>

<!-- Section 3: Kutipan / Pengantar & Slug Undangan -->
<section class="bg-white rounded-2xl border border-border p-5 sm:p-6 shadow-sm space-y-5">
    <div class="flex items-center gap-3 pb-4 border-b border-border">
        <div class="size-10 rounded-xl bg-primary/10 flex items-center justify-center text-primary shrink-0">
            <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />
            </svg>
        </div>
        <div>
            <h2 class="font-bold text-base sm:text-lg text-foreground">Kutipan &amp; Tautan Undangan</h2>
            <p class="text-xs text-secondary">Tambahkan doa/kutipan pembuka serta atur URL unik undangan Anda.</p>
        </div>
    </div>

    <div>
        <label for="couple_story_intro" class="block text-xs font-semibold text-foreground mb-1.5">
            Kutipan / Doa Pembuka
        </label>
        <textarea
            id="couple_story_intro"
            rows="3"
            wire:model.live.debounce.300ms="couple_story_intro"
            placeholder="Tuliskan ayat, doa, atau kutipan pengantar pernikahan..."
            class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all resize-none"
        ></textarea>
        @error('couple_story_intro')
            <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <div class="flex items-center justify-between gap-2 mb-1.5">
            <label for="slug" class="block text-xs font-semibold text-foreground">
                Slug URL Undangan
            </label>
            @if ($canUseCustomSlug)
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-success/15 text-success">
                    Custom Slug Aktif
                </span>
            @else
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-muted text-secondary">
                    Slug Otomatis (Paket {{ $tierName ?? 'Free' }})
                </span>
            @endif
        </div>

        @if ($canUseCustomSlug)
            <div class="flex items-center rounded-xl border border-border bg-muted/25 focus-within:bg-white focus-within:border-primary focus-within:ring-2 focus-within:ring-primary/20 overflow-hidden transition-all">
                <span class="px-3.5 py-2.5 text-xs font-mono text-secondary bg-muted/60 border-r border-border shrink-0">
                    {{ parse_url(config('app.url'), PHP_URL_HOST) ?: 'nikahdigital.id' }}/
                </span>
                <input
                    id="slug"
                    type="text"
                    wire:model.live.debounce.300ms="slug"
                    placeholder="raka-dina-oktober"
                    class="w-full px-3 py-2.5 text-sm font-mono bg-transparent border-0 focus:ring-0 outline-none"
                />
            </div>
            <p class="text-[11px] text-secondary mt-1.5">
                Kosongkan untuk generate otomatis. Hanya huruf kecil, angka, dan tanda hubung (`-`).
            </p>
        @else
            <div class="flex items-center justify-between gap-3 rounded-xl border border-border bg-card-grey/60 px-3.5 py-2.5 text-xs">
                <span class="font-mono text-secondary truncate">
                    {{ filled($slug) ? url('/'.$slug) : 'Dibuat otomatis saat draft disimpan' }}
                </span>
                <a
                    href="{{ route('subscription.index') }}"
                    wire:navigate
                    class="font-bold text-primary hover:underline shrink-0"
                >
                    Upgrade untuk Custom Slug
                </a>
            </div>
        @endif

        @error('slug')
            <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
        @enderror
    </div>
</section>

@if ($showMusicSettings ?? false)
    <!-- Section 4: Musik Latar Undangan (Hanya di Editor) -->
    <section class="bg-white rounded-2xl border border-border p-5 sm:p-6 shadow-sm space-y-4">
        <div class="flex items-start justify-between gap-4 pb-3 border-b border-border">
            <div class="flex items-center gap-3 min-w-0">
                <div class="size-10 rounded-xl bg-primary/10 flex items-center justify-center text-primary shrink-0">
                    <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M9 18V5l12-2v13" />
                        <circle cx="6" cy="18" r="3" />
                        <circle cx="18" cy="16" r="3" />
                    </svg>
                </div>
                <div class="min-w-0">
                    <h2 class="font-bold text-base sm:text-lg text-foreground">Musik Latar Undangan</h2>
                    <p class="text-xs text-secondary">Putar instrumen otomatis dalam mode hening (<em>muted</em>) dengan tombol unmute untuk tamu.</p>
                </div>
            </div>

            <label class="inline-flex items-center gap-2 cursor-pointer shrink-0 pt-1">
                <input
                    id="music_enabled"
                    type="checkbox"
                    wire:model.live="music_enabled"
                    class="rounded border-border text-primary focus:ring-primary/30"
                />
                <span class="text-xs font-semibold {{ ($music_enabled ?? false) ? 'text-primary' : 'text-secondary' }}">
                    {{ ($music_enabled ?? false) ? 'Aktif' : 'Nonaktif' }}
                </span>
            </label>
        </div>

        @if ($music_enabled ?? false)
            <div class="space-y-3">
                <div class="flex flex-wrap items-center gap-2">
                    @foreach (\App\Services\InvitationDraftService::MUSIC_PRESETS as $presetPath => $presetLabel)
                        <button
                            type="button"
                            wire:click="$set('music_url', '{{ $presetPath }}')"
                            class="px-3.5 py-1.5 rounded-full text-xs font-semibold border transition-colors cursor-pointer {{ ($music_url ?? '') === $presetPath ? 'bg-primary text-white border-primary' : 'bg-card-grey/50 text-foreground border-border hover:bg-muted' }}"
                        >
                            {{ $presetLabel }}
                        </button>
                    @endforeach
                </div>

                <div>
                    <label for="music_url" class="block text-xs font-semibold text-foreground mb-1.5">
                        Preset Bawaan atau URL Audio HTTPS Eksternal
                    </label>
                    <input
                        id="music_url"
                        type="text"
                        wire:model.live.debounce.300ms="music_url"
                        placeholder="audio/romantic-piano.wav atau https://cdn.example.com/music.mp3"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-xs font-mono transition-all"
                    />
                    <p class="text-[11px] text-secondary mt-1.5">
                        Biarkan preset bawaan atau masukkan tautan audio langsung (<code class="font-mono">https://...</code> format MP3/OGG/WAV).
                    </p>
                    @error('music_url')
                        <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        @endif
    </section>
@endif
