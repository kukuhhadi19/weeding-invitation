@props([
    'photos' => [],
])

@php
    $galleryItems = is_array($photos)
        ? array_values(array_filter($photos, fn ($item) => is_array($item) && filled($item['url'] ?? null)))
        : [];
    $galleryWidgetId = 'inv-gallery-'.substr(md5(json_encode($galleryItems).uniqid('', true)), 0, 8);
@endphp

@if (count($galleryItems) > 0)
    <section id="{{ $galleryWidgetId }}" class="space-y-4">
        <div class="text-center space-y-1">
            <h3 class="inv-heading text-xl font-bold" style="color: var(--inv-primary);">Galeri Foto</h3>
            <p class="text-xs text-slate-500">Momen bahagia kami berdua</p>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-3 gap-2.5 sm:gap-3.5">
            @foreach ($galleryItems as $index => $photo)
                @php
                    $isHeroSpan = $index === 0 && count($galleryItems) % 2 === 1;
                    $caption = (string) ($photo['caption'] ?? '');
                @endphp

                <button
                    type="button"
                    data-gallery-open
                    data-photo-url="{{ $photo['url'] }}"
                    data-photo-caption="{{ $caption }}"
                    class="{{ $isHeroSpan ? 'col-span-2 md:col-span-1 aspect-[16/10] md:aspect-square' : 'aspect-square' }} group relative rounded-2xl overflow-hidden border bg-slate-100 cursor-pointer block text-left shadow-sm"
                    style="border-color: var(--inv-accent);"
                >
                    <img
                        src="{{ $photo['url'] }}"
                        alt="{{ $caption !== '' ? $caption : 'Foto Galeri #'.($index + 1) }}"
                        loading="lazy"
                        decoding="async"
                        class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                    />
                    @if ($caption !== '')
                        <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/75 via-black/35 to-transparent p-2.5">
                            <p class="text-[11px] font-medium text-white line-clamp-2">{{ $caption }}</p>
                        </div>
                    @endif
                </button>
            @endforeach
        </div>

        <!-- Lightbox Modal -->
        <div
            data-gallery-lightbox
            class="fixed inset-0 bg-black/85 z-[120] hidden items-center justify-center p-4 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            aria-label="Pratinjau foto galeri"
        >
            <div class="relative max-w-lg w-full space-y-3 text-center">
                <button
                    type="button"
                    data-gallery-close
                    aria-label="Tutup foto"
                    class="ml-auto size-9 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center cursor-pointer"
                >
                    <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M18 6 6 18" />
                        <path d="m6 6 12 12" />
                    </svg>
                </button>
                <img
                    data-lightbox-img
                    src=""
                    alt=""
                    class="w-full max-h-[75vh] object-contain rounded-2xl shadow-2xl mx-auto"
                />
                <p data-lightbox-caption class="text-xs text-white/90 px-2"></p>
            </div>
        </div>
    </section>

    <script>
        (function () {
            const root = document.getElementById(@js($galleryWidgetId));
            if (!root) return;

            const modal = root.querySelector('[data-gallery-lightbox]');
            const modalImg = root.querySelector('[data-lightbox-img]');
            const modalCaption = root.querySelector('[data-lightbox-caption]');
            const closeBtn = root.querySelector('[data-gallery-close]');

            if (!modal || !modalImg) return;

            const closeModal = () => {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
                modalImg.setAttribute('src', '');
            };

            root.querySelectorAll('[data-gallery-open]').forEach((trigger) => {
                trigger.addEventListener('click', () => {
                    const url = trigger.getAttribute('data-photo-url') || '';
                    const caption = trigger.getAttribute('data-photo-caption') || '';
                    modalImg.setAttribute('src', url);
                    modalImg.setAttribute('alt', caption || 'Foto Galeri');
                    if (modalCaption) {
                        modalCaption.textContent = caption;
                    }
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                });
            });

            if (closeBtn) {
                closeBtn.addEventListener('click', closeModal);
            }

            modal.addEventListener('click', (event) => {
                if (event.target === modal) {
                    closeModal();
                }
            });
        })();
    </script>
@endif
