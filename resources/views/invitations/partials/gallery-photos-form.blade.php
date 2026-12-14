@php
    $usedCount = $galleryQuota['used'] ?? count($galleryPhotos);
    $limitCount = $galleryQuota['limit'] ?? 5;
    $isUnlimited = (bool) ($galleryQuota['is_unlimited'] ?? false);
    $limitReached = (bool) ($galleryQuota['limit_reached'] ?? false);
@endphp

<div class="space-y-5">
    <!-- Section Header & Quota Summary -->
    <div class="bg-white rounded-2xl border border-border p-5 sm:p-6 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-3 min-w-0">
            <div class="size-10 rounded-xl bg-primary/10 flex items-center justify-center text-primary shrink-0">
                <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect width="18" height="18" x="3" y="3" rx="2" ry="2" />
                    <circle cx="9" cy="9" r="2" />
                    <path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21" />
                </svg>
            </div>
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="font-bold text-base sm:text-lg text-foreground">Galeri Foto Pre-Wedding</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $limitReached ? 'bg-error/15 text-error' : 'bg-muted text-foreground' }}">
                        {{ $isUnlimited ? "{$usedCount} Foto (Unlimited)" : "{$usedCount} / {$limitCount} Foto" }}
                    </span>
                </div>
                <p class="text-xs text-secondary mt-0.5">
                    Unggah banyak foto sekaligus (JPEG/PNG/WebP, maks. 5 MB). Otomatis dikonversi ke WebP (&le; 1 MB).
                </p>
            </div>
        </div>

        @if ($limitReached)
            <a
                href="{{ route('subscription.index') }}"
                wire:navigate
                class="px-4 py-2 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-xs transition-colors shrink-0 shadow-sm shadow-primary/25"
            >
                Upgrade Kuota Foto &rarr;
            </a>
        @endif
    </div>

    <!-- Upload Dropzone (Diadaptasi dari templates/create-edit-invitation.html) -->
    @if ($limitReached)
        <div class="rounded-2xl bg-error/10 border border-error/30 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1 text-xs sm:text-sm">
                <p class="font-bold text-foreground">Kuota Galeri Foto Sudah Penuh</p>
                <p class="text-secondary">
                    Paket <strong>{{ $galleryQuota['tier_name'] ?? 'Free' }}</strong> mendukung maksimal <strong>{{ $limitCount }} foto</strong> per undangan. Hapus foto lama atau upgrade paket Anda.
                </p>
            </div>
            <a
                href="{{ route('subscription.index') }}"
                wire:navigate
                class="px-4 py-2 rounded-full bg-error text-white font-bold text-xs shrink-0 text-center"
            >
                Lihat Paket
            </a>
        </div>
    @else
        <div
            x-data="{
                dropping: false,
                handleDrop(event) {
                    this.dropping = false;
                    const files = event.dataTransfer?.files;
                    if (!files || !files.length) return;
                    $wire.uploadMultiple('photoUploads', Array.from(files));
                }
            }"
            class="bg-white rounded-2xl border border-border p-5 sm:p-6 shadow-sm space-y-4"
        >
            <label
                for="galleryPhotoInput"
                @dragover.prevent="dropping = true"
                @dragleave.prevent="dropping = false"
                @drop.prevent="handleDrop($event)"
                :class="dropping ? 'border-primary bg-primary/5' : 'border-border hover:bg-muted/40'"
                class="border-2 border-dashed rounded-2xl p-7 text-center transition-colors cursor-pointer block group"
            >
                <input
                    id="galleryPhotoInput"
                    type="file"
                    multiple
                    accept="image/jpeg,image/png,image/webp"
                    wire:model="photoUploads"
                    class="sr-only"
                />

                <div class="size-14 bg-primary/10 rounded-full flex items-center justify-center mx-auto mb-3 group-hover:scale-105 transition-transform text-primary">
                    <svg class="size-7" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 14.899A7 7 0 1 1 15.71 8h1.79a4.5 4.5 0 0 1 2.5 8.242" />
                        <path d="M12 12v9" />
                        <path d="m16 16-4-4-4 4" />
                    </svg>
                </div>

                <p class="font-bold text-sm text-foreground">
                    Klik untuk pilih banyak foto atau seret &amp; lepas ke sini
                </p>
                <p class="text-xs text-secondary mt-1">
                    Format JPEG, PNG, atau WebP &bull; Maksimal 5 MB per foto &bull; Sisa kuota:
                    <strong>{{ $isUnlimited ? 'Unlimited' : ($galleryQuota['remaining'] ?? 0).' foto' }}</strong>
                </p>

                <div
                    wire:loading
                    wire:target="photoUploads,uploadGalleryPhotos"
                    class="mt-3 inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-primary/10 text-primary text-xs font-bold"
                >
                    <span>Mengoptimasi &amp; mengonversi gambar ke WebP...</span>
                </div>
            </label>

            @error('photoUploads')
                <p class="text-xs text-error font-medium">{{ $message }}</p>
            @enderror
            @error('photoUploads.*')
                <p class="text-xs text-error font-medium">{{ $message }}</p>
            @enderror
        </div>
    @endif

    <!-- Gallery Photo Grid + Drag-and-Drop Reorder -->
    <div class="bg-white rounded-2xl border border-border p-5 sm:p-6 shadow-sm space-y-4">
        <div class="flex items-center justify-between gap-2">
            <div>
                <h3 class="font-bold text-sm sm:text-base text-foreground">Urutan Foto Galeri</h3>
                <p class="text-xs text-secondary">Seret kartu foto (*drag &amp; drop*) atau gunakan tombol panah untuk mengatur urutan tampil.</p>
            </div>
        </div>

        @if (count($galleryPhotos) === 0)
            <div class="rounded-2xl border border-dashed border-border bg-card-grey/40 p-8 text-center text-xs text-secondary">
                Belum ada foto yang diunggah untuk undangan ini.
            </div>
        @else
            <div
                x-data="{
                    draggingId: null,
                    orderedIds: @js($galleryPhotos->pluck('id')->values()->all()),
                    syncIds() {
                        this.orderedIds = Array.from(this.$el.querySelectorAll('[data-photo-id]')).map((el) => Number(el.getAttribute('data-photo-id')));
                    },
                    onDragStart(id) {
                        this.syncIds();
                        this.draggingId = id;
                    },
                    onDrop(targetId) {
                        if (this.draggingId === null || this.draggingId === targetId) return;
                        this.syncIds();
                        const fromIndex = this.orderedIds.indexOf(this.draggingId);
                        const toIndex = this.orderedIds.indexOf(targetId);
                        if (fromIndex === -1 || toIndex === -1) return;
                        const moved = this.orderedIds.splice(fromIndex, 1)[0];
                        this.orderedIds.splice(toIndex, 0, moved);
                        this.draggingId = null;
                        $wire.reorderGalleryPhotos(this.orderedIds);
                    }
                }"
                class="grid grid-cols-1 sm:grid-cols-2 gap-4"
            >
                @foreach ($galleryPhotos as $index => $photo)
                    <article
                        wire:key="gallery-card-{{ $photo->id }}-{{ $photo->sort_order }}"
                        data-photo-id="{{ $photo->id }}"
                        draggable="true"
                        @dragstart="onDragStart({{ $photo->id }})"
                        @dragover.prevent
                        @drop.prevent="onDrop({{ $photo->id }})"
                        @dragend="draggingId = null"
                        :class="draggingId === {{ $photo->id }} ? 'opacity-60 ring-2 ring-primary' : ''"
                        class="rounded-2xl border border-border bg-card-grey/25 overflow-hidden flex flex-col transition-all cursor-grab active:cursor-grabbing"
                    >
                        <div class="relative aspect-[4/3] bg-muted overflow-hidden">
                            <img
                                src="{{ $photo->url() }}"
                                alt="{{ $photo->caption ?: 'Foto Galeri #'.($index + 1) }}"
                                loading="lazy"
                                class="w-full h-full object-cover"
                            />
                            <span class="absolute top-2.5 left-2.5 px-2.5 py-0.5 rounded-full bg-foreground/85 text-white text-[10px] font-bold">
                                #{{ $index + 1 }} &bull; WEBP
                            </span>
                        </div>

                        <div class="p-3.5 space-y-2.5 flex-1 flex flex-col">
                            <input
                                type="text"
                                value="{{ $photo->caption }}"
                                wire:change="updatePhotoCaption({{ $photo->id }}, $event.target.value)"
                                placeholder="Tambah keterangan foto (opsional)..."
                                aria-label="Keterangan foto #{{ $index + 1 }}"
                                class="w-full px-3 py-1.5 rounded-xl border border-border bg-white text-xs focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none"
                            />

                            <div class="flex items-center justify-between gap-2 pt-1 mt-auto">
                                <div class="flex items-center gap-1">
                                    <button
                                        type="button"
                                        wire:click="moveGalleryPhotoUp({{ $photo->id }})"
                                        @disabled($index === 0)
                                        title="Geser maju"
                                        aria-label="Geser foto #{{ $index + 1 }} ke kiri"
                                        class="size-7 rounded-lg ring-1 ring-border bg-white hover:bg-muted flex items-center justify-center text-secondary hover:text-foreground cursor-pointer disabled:opacity-35 disabled:cursor-not-allowed"
                                    >
                                        <svg class="size-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="m15 18-6-6 6-6" />
                                        </svg>
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="moveGalleryPhotoDown({{ $photo->id }})"
                                        @disabled($index === count($galleryPhotos) - 1)
                                        title="Geser mundur"
                                        aria-label="Geser foto #{{ $index + 1 }} ke kanan"
                                        class="size-7 rounded-lg ring-1 ring-border bg-white hover:bg-muted flex items-center justify-center text-secondary hover:text-foreground cursor-pointer disabled:opacity-35 disabled:cursor-not-allowed"
                                    >
                                        <svg class="size-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="m9 18 6-6-6-6" />
                                        </svg>
                                    </button>
                                </div>

                                <button
                                    type="button"
                                    wire:click="deleteGalleryPhoto({{ $photo->id }})"
                                    aria-label="Hapus foto #{{ $index + 1 }}"
                                    class="px-3 py-1 rounded-full ring-1 ring-error/30 bg-error/10 hover:bg-error hover:text-white text-error font-semibold text-[11px] transition-colors cursor-pointer"
                                >
                                    Hapus
                                </button>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif

        @error('caption')
            <p class="text-xs text-error font-medium">{{ $message }}</p>
        @enderror
    </div>
</div>
