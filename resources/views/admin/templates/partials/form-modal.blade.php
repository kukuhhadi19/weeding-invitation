<div class="fixed inset-0 bg-black/60 z-[100] flex items-center justify-center p-4 backdrop-blur-sm">
    <div class="bg-white rounded-3xl w-full max-w-4xl max-h-[92vh] overflow-y-auto shadow-2xl">
        <div class="px-6 py-5 border-b border-border flex items-start justify-between sticky top-0 bg-white z-20">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-secondary">Editor Template</p>
                <h3 class="font-bold text-2xl text-foreground mt-0.5">
                    {{ $editingId ? 'Edit Template' : 'Buat Template Baru' }}
                </h3>
            </div>
            <button type="button" wire:click="closeFormModal" class="size-9 rounded-full hover:bg-muted flex items-center justify-center text-secondary cursor-pointer">
                <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 6 6 18" />
                    <path d="m6 6 12 12" />
                </svg>
            </button>
        </div>

        <form
            wire:submit="save"
            wire:key="template-form-{{ $editingId ?? 'create' }}"
            x-data="templateIdentifierSync({ isEditing: @js((bool) $editingId), slugEdited: @js($slugManuallyEdited), keyEdited: @js($templateKeyManuallyEdited) })"
            class="p-6 flex flex-col gap-5"
        >
            <!-- Metadata Inputs: Name, Slug, Template Key, Category, Status, Thumbnail, Layout, Tier -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="flex flex-col gap-1.5">
                    <label for="tpl-name" class="text-xs font-medium text-secondary">Nama Template</label>
                    <input
                        wire:model="name"
                        x-ref="nameInput"
                        @input="syncFromName($event.target.value)"
                        id="tpl-name"
                        type="text"
                        placeholder="Classic Floral"
                        class="w-full bg-white border border-border rounded-xl px-4 py-2.5 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                    />
                    <x-input-error :messages="$errors->get('name')" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <label for="tpl-slug" class="text-xs font-medium text-secondary">Slug</label>
                        <button
                            type="button"
                            x-show="!isEditing && (slugEdited || keyEdited)"
                            @click="resetFromName()"
                            class="text-[11px] font-semibold text-primary hover:underline cursor-pointer"
                            style="display: none;"
                        >
                            Sinkronkan dari nama
                        </button>
                    </div>
                    <input
                        wire:model="slug"
                        x-ref="slugInput"
                        @input="handleIdentifierInput('slug', $event.target.value)"
                        id="tpl-slug"
                        type="text"
                        placeholder="classic-floral"
                        class="w-full bg-white border border-border rounded-xl px-4 py-2.5 text-sm font-mono text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                    />
                    <x-input-error :messages="$errors->get('slug')" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="tpl-key" class="text-xs font-medium text-secondary">Template Key</label>
                    <input
                        wire:model="template_key"
                        x-ref="keyInput"
                        @input="handleIdentifierInput('key', $event.target.value)"
                        id="tpl-key"
                        type="text"
                        placeholder="classic-floral"
                        class="w-full bg-white border border-border rounded-xl px-4 py-2.5 text-sm font-mono text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                    />
                    <x-input-error :messages="$errors->get('template_key')" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="tpl-category" class="text-xs font-medium text-secondary">Kategori</label>
                    <select
                        wire:model="category_id"
                        id="tpl-category"
                        class="w-full bg-white border border-border rounded-xl px-4 py-2.5 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                    >
                        <option value="">Pilih kategori...</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}">
                                {{ $category->name }}{{ $category->is_active ? '' : ' (Diarsipkan)' }}
                            </option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('category_id')" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="tpl-status" class="text-xs font-medium text-secondary">Status</label>
                    <select
                        wire:model="is_active"
                        id="tpl-status"
                        class="w-full bg-white border border-border rounded-xl px-4 py-2.5 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                    >
                        <option value="0">Draft (Nonaktif)</option>
                        <option value="1">Aktif</option>
                    </select>
                    <x-input-error :messages="$errors->get('is_active')" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="tpl-thumbnail" class="text-xs font-medium text-secondary">Preview Image</label>
                    <div class="rounded-xl border border-border bg-white px-3 py-2 flex items-center gap-3">
                        <label
                            for="tpl-thumbnail"
                            class="px-4 py-1.5 rounded-full bg-primary hover:bg-primary-hover text-white text-xs font-bold cursor-pointer shrink-0 transition-colors"
                        >
                            Browse...
                        </label>
                        <span class="text-xs text-secondary truncate flex-1">
                            @if ($thumbnailUpload)
                                {{ $thumbnailUpload->getClientOriginalName() }}
                            @elseif ($existingThumbnail)
                                Thumbnail tersimpan
                            @else
                                Belum ada file dipilih.
                            @endif
                        </span>
                        @if ($existingThumbnail || $thumbnailUpload)
                            <button type="button" wire:click="removeThumbnail" class="text-xs font-bold text-error hover:underline cursor-pointer shrink-0">
                                Hapus
                            </button>
                        @endif
                        <input
                            wire:model="thumbnailUpload"
                            id="tpl-thumbnail"
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            class="sr-only"
                        />
                    </div>
                    <p class="text-[11px] text-secondary">Unggah gambar preview (PNG/JPG/WebP, maks 5MB).</p>
                    <x-input-error :messages="$errors->get('thumbnailUpload')" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="tpl-blade-path" class="text-xs font-medium text-secondary">Layout Varian (Blade Path)</label>
                    <select
                        wire:model.live="blade_path"
                        id="tpl-blade-path"
                        class="w-full bg-white border border-border rounded-xl px-4 py-2.5 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                    >
                        @foreach ($layouts as $path => $meta)
                            <option value="{{ $path }}">{{ $meta['label'] }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('blade_path')" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="tpl-premium" class="text-xs font-medium text-secondary">Akses Paket</label>
                    <select
                        wire:model="is_premium"
                        id="tpl-premium"
                        class="w-full bg-white border border-border rounded-xl px-4 py-2.5 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                    >
                        <option value="0">Gratis (Semua Paket)</option>
                        <option value="1">Premium (Paket Berbayar)</option>
                    </select>
                    <x-input-error :messages="$errors->get('is_premium')" />
                </div>
            </div>

            <!-- Section 2: 2-Column Locked Theme Settings & Live Theme Preview -->
            <div class="rounded-2xl border border-border bg-card-grey/25 p-5 grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                <div class="lg:col-span-6 flex flex-col gap-4">
                    @include('admin.templates.partials.theme-settings-panel')
                </div>

                <div class="lg:col-span-6 flex flex-col gap-4">
                    @include('admin.templates.partials.live-preview-panel')
                    @include('admin.templates.partials.color-recommendation-panel')
                </div>
            </div>

            <!-- Footer Buttons -->
            <div class="grid grid-cols-2 gap-3 pt-2">
                <button type="submit" class="w-full py-3.5 rounded-full bg-primary hover:bg-primary-hover text-white text-sm font-bold cursor-pointer transition-colors shadow-sm shadow-primary/20">
                    {{ $editingId ? 'Simpan Perubahan' : 'Simpan Template' }}
                </button>
                <button type="button" wire:click="closeFormModal" class="w-full py-3.5 rounded-full ring-1 ring-border bg-white text-sm font-semibold text-foreground hover:bg-muted cursor-pointer transition-colors">
                    Batal
                </button>
            </div>
        </form>
    </div>
</div>
