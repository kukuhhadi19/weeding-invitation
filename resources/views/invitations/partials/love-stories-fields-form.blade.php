@php
    $storyCount = count($loveStories);
    $minStories = \App\Services\InvitationStoryGiftService::MIN_LOVE_STORIES;
    $maxStories = \App\Services\InvitationStoryGiftService::MAX_LOVE_STORIES;
@endphp

<div class="space-y-5">
    <!-- Section Header Card -->
    <div class="bg-white rounded-2xl border border-border p-5 sm:p-6 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-3 min-w-0">
            <div class="size-10 rounded-xl bg-primary/10 flex items-center justify-center text-primary shrink-0">
                <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z" />
                </svg>
            </div>
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="font-bold text-base sm:text-lg text-foreground">Timeline Kisah Cinta</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-muted text-foreground">
                        {{ $storyCount }} / {{ $maxStories }} Cerita
                    </span>
                </div>
                <p class="text-xs text-secondary mt-0.5">
                    Ceritakan perjalanan cinta Anda secara kronologis (minimal {{ $minStories }}, maksimal {{ $maxStories }} momen).
                </p>
            </div>
        </div>

        <button
            type="button"
            wire:click="addLoveStory"
            @disabled($storyCount >= $maxStories)
            class="px-4 py-2 rounded-full bg-primary/10 text-primary hover:bg-primary hover:text-white font-bold text-xs transition-colors cursor-pointer shrink-0 disabled:opacity-45 disabled:cursor-not-allowed"
        >
            + Tambah Cerita
        </button>
    </div>

    @error('loveStories')
        <div class="rounded-2xl bg-error/10 border border-error/30 px-4 py-3 text-xs sm:text-sm font-medium text-error">
            {{ $message }}
        </div>
    @enderror

    <!-- Love Story Cards -->
    <div class="space-y-4">
        @foreach ($loveStories as $index => $story)
            <section
                wire:key="love-story-item-{{ $index }}"
                class="bg-white rounded-2xl border border-border p-5 sm:p-6 shadow-sm space-y-4"
            >
                <div class="flex items-center justify-between gap-3 pb-3 border-b border-border">
                    <div class="flex items-center gap-2.5">
                        <span class="size-7 rounded-full bg-primary text-white text-xs font-bold flex items-center justify-center shrink-0">
                            {{ $index + 1 }}
                        </span>
                        <h3 class="font-bold text-sm text-foreground">
                            {{ filled($story['title'] ?? null) ? $story['title'] : 'Momen Kisah Cinta #'.($index + 1) }}
                        </h3>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        <button
                            type="button"
                            wire:click="moveLoveStoryUp({{ $index }})"
                            @disabled($index === 0)
                            title="Pindah ke atas"
                            aria-label="Geser cerita #{{ $index + 1 }} ke atas"
                            class="size-8 rounded-lg ring-1 ring-border hover:bg-muted flex items-center justify-center text-secondary hover:text-foreground transition-colors cursor-pointer disabled:opacity-35 disabled:cursor-not-allowed"
                        >
                            <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="m18 15-6-6-6 6" />
                            </svg>
                        </button>
                        <button
                            type="button"
                            wire:click="moveLoveStoryDown({{ $index }})"
                            @disabled($index === $storyCount - 1)
                            title="Pindah ke bawah"
                            aria-label="Geser cerita #{{ $index + 1 }} ke bawah"
                            class="size-8 rounded-lg ring-1 ring-border hover:bg-muted flex items-center justify-center text-secondary hover:text-foreground transition-colors cursor-pointer disabled:opacity-35 disabled:cursor-not-allowed"
                        >
                            <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="m6 9 6 6 6-6" />
                            </svg>
                        </button>
                        <button
                            type="button"
                            wire:click="removeLoveStory({{ $index }})"
                            @disabled($storyCount <= $minStories)
                            title="{{ $storyCount <= $minStories ? 'Minimal 1 cerita wajib dipertahankan' : 'Hapus cerita ini' }}"
                            aria-label="Hapus cerita #{{ $index + 1 }}"
                            class="size-8 rounded-lg ring-1 ring-border hover:bg-error/10 hover:text-error hover:border-error/30 flex items-center justify-center text-secondary transition-colors cursor-pointer disabled:opacity-35 disabled:cursor-not-allowed"
                        >
                            <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 6h18" />
                                <path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6" />
                                <path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2" />
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="sm:col-span-2">
                        <label for="story_title_{{ $index }}" class="block text-xs font-semibold text-foreground mb-1.5">
                            Judul Momen <span class="text-error">*</span>
                        </label>
                        <input
                            id="story_title_{{ $index }}"
                            type="text"
                            wire:model.live.debounce.300ms="loveStories.{{ $index }}.title"
                            placeholder="Contoh: Pertama Kali Bertemu"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all"
                        />
                        @error("loveStories.{$index}.title")
                            <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="story_date_{{ $index }}" class="block text-xs font-semibold text-foreground mb-1.5">
                            Tanggal Momen <span class="text-error">*</span>
                        </label>
                        <input
                            id="story_date_{{ $index }}"
                            type="date"
                            wire:model.live="loveStories.{{ $index }}.story_date"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all"
                        />
                        @error("loveStories.{$index}.story_date")
                            <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div>
                    <label for="story_description_{{ $index }}" class="block text-xs font-semibold text-foreground mb-1.5">
                        Deskripsi Cerita <span class="text-error">*</span>
                    </label>
                    <textarea
                        id="story_description_{{ $index }}"
                        rows="3"
                        wire:model.live.debounce.300ms="loveStories.{{ $index }}.description"
                        placeholder="Ceritakan kisah singkat di balik momen spesial ini..."
                        class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all resize-none"
                    ></textarea>
                    @error("loveStories.{$index}.description")
                        <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
                    @enderror
                </div>
            </section>
        @endforeach
    </div>

    <div class="flex justify-end pt-1">
        <button
            type="button"
            wire:click="saveLoveStories"
            wire:loading.attr="disabled"
            class="px-6 py-2.5 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-sm cursor-pointer transition-colors shadow-sm shadow-primary/30 disabled:opacity-60"
        >
            <span wire:loading.remove wire:target="saveLoveStories">Simpan Kisah Cinta</span>
            <span wire:loading wire:target="saveLoveStories">Menyimpan Kisah...</span>
        </button>
    </div>
</div>
