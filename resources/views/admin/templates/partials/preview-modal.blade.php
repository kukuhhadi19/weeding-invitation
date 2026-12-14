<div class="fixed inset-0 bg-black/70 z-[100] flex items-center justify-center p-4 backdrop-blur-sm">
    <div class="bg-white rounded-3xl w-full max-w-5xl h-[90vh] overflow-hidden shadow-2xl flex flex-col">
        <div class="px-6 py-4 border-b border-border flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="font-bold text-lg text-foreground">Preview Dinamis: {{ $previewingTemplate->name }}</h3>
                <p class="text-xs text-secondary">Menggunakan data dummy pernikahan &amp; konfigurasi tema terkunci.</p>
            </div>

            <div class="flex items-center gap-2">
                <button
                    type="button"
                    wire:click="$set('previewViewport', 'mobile')"
                    class="px-4 py-1.5 rounded-full text-xs font-bold cursor-pointer {{ $previewViewport === 'mobile' ? 'bg-foreground text-white' : 'bg-muted text-secondary hover:text-foreground' }}"
                >
                    Mobile (375px)
                </button>
                <button
                    type="button"
                    wire:click="$set('previewViewport', 'desktop')"
                    class="px-4 py-1.5 rounded-full text-xs font-bold cursor-pointer {{ $previewViewport === 'desktop' ? 'bg-foreground text-white' : 'bg-muted text-secondary hover:text-foreground' }}"
                >
                    Desktop (Full)
                </button>
                <a
                    href="{{ route('admin.templates.preview', $previewingTemplate) }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="px-4 py-1.5 rounded-full ring-1 ring-border text-xs font-semibold text-foreground hover:bg-muted"
                >
                    Tab Baru &rarr;
                </a>
                <button type="button" wire:click="closePreview" class="size-8 rounded-full hover:bg-muted flex items-center justify-center text-secondary cursor-pointer ml-1">
                    <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M18 6 6 18" />
                        <path d="m6 6 12 12" />
                    </svg>
                </button>
            </div>
        </div>

        <div class="flex-1 bg-muted p-4 md:p-6 overflow-auto flex justify-center">
            <iframe
                src="{{ route('admin.templates.preview', $previewingTemplate) }}"
                title="Preview {{ $previewingTemplate->name }}"
                class="bg-white rounded-2xl border border-border shadow-xl h-full transition-all duration-300 {{ $previewViewport === 'mobile' ? 'w-[375px]' : 'w-full' }}"
            ></iframe>
        </div>
    </div>
</div>
