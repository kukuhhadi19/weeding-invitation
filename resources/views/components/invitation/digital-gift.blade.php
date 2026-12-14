@props([
    'accounts' => [],
])

@php
    $normalizedAccounts = is_array($accounts) ? array_values(array_filter($accounts, 'is_array')) : [];
    $giftWidgetId = 'inv-gift-'.substr(md5(json_encode($normalizedAccounts).uniqid('', true)), 0, 8);
@endphp

@if (count($normalizedAccounts) > 0)
    <section
        id="{{ $giftWidgetId }}"
        class="rounded-2xl p-5 text-center space-y-4 border"
        style="background-color: var(--inv-secondary); border-color: var(--inv-accent);"
    >
        <div class="space-y-1">
            <h3 class="inv-heading text-lg font-bold" style="color: var(--inv-primary);">Hadiah Digital</h3>
            <p class="text-xs text-slate-600">
                Doa restu Anda adalah hadiah terindah. Namun apabila berkenan memberi tanda kasih, dapat disalurkan melalui rekening berikut:
            </p>
        </div>

        <div class="grid grid-cols-1 {{ count($normalizedAccounts) > 1 ? 'md:grid-cols-2' : '' }} gap-3 text-left">
            @foreach ($normalizedAccounts as $index => $gift)
                @php
                    $isEwallet = ($gift['type'] ?? 'bank') === 'ewallet';
                    $accountNumber = (string) ($gift['account_number'] ?? '');
                    $accountName = (string) ($gift['account_name'] ?? '');
                    $provider = (string) ($gift['provider'] ?? 'Transfer Bank');
                @endphp

                <div
                    data-gift-card
                    class="bg-white rounded-2xl p-4 border shadow-sm space-y-3"
                    style="border-color: var(--inv-accent);"
                >
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <span
                                class="size-8 rounded-xl flex items-center justify-center shrink-0"
                                style="background-color: var(--inv-secondary); color: var(--inv-primary);"
                                aria-hidden="true"
                            >
                                @if ($isEwallet)
                                    <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <rect width="14" height="20" x="5" y="2" rx="2" ry="2" />
                                        <path d="M12 18h.01" />
                                    </svg>
                                @else
                                    <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <rect width="20" height="14" x="2" y="5" rx="2" />
                                        <line x1="2" x2="22" y1="10" y2="10" />
                                    </svg>
                                @endif
                            </span>
                            <div class="min-w-0">
                                <p class="font-bold text-sm text-slate-900 truncate">{{ $provider }}</p>
                                <p class="text-[11px] text-slate-500 truncate">a.n. {{ $accountName }}</p>
                            </div>
                        </div>

                        <span
                            class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider shrink-0"
                            style="background-color: var(--inv-secondary); color: var(--inv-primary);"
                        >
                            {{ $isEwallet ? 'E-Wallet' : 'Transfer Bank' }}
                        </span>
                    </div>

                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 pt-2 border-t border-slate-100">
                        <p class="font-mono font-bold text-sm sm:text-base tracking-wide text-slate-900 select-all">
                            {{ $accountNumber }}
                        </p>

                        <button
                            type="button"
                            data-copy-account="{{ $accountNumber }}"
                            class="inv-btn inline-flex items-center justify-center gap-1.5 px-3.5 py-2 text-[11px] font-bold cursor-pointer transition-opacity hover:opacity-90 shrink-0"
                        >
                            <svg class="size-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect width="14" height="14" x="8" y="8" rx="2" ry="2" />
                                <path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2" />
                            </svg>
                            <span data-copy-label>Salin Nomor Rekening</span>
                        </button>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    <script>
        (function () {
            const container = document.getElementById(@js($giftWidgetId));
            if (!container) return;

            const fallbackCopy = (text) => {
                const textarea = document.createElement('textarea');
                textarea.value = text;
                textarea.setAttribute('readonly', '');
                textarea.style.position = 'fixed';
                textarea.style.opacity = '0';
                document.body.appendChild(textarea);
                textarea.select();
                try {
                    document.execCommand('copy');
                } finally {
                    document.body.removeChild(textarea);
                }
            };

            container.querySelectorAll('[data-copy-account]').forEach((button) => {
                button.addEventListener('click', async () => {
                    const accountNumber = button.getAttribute('data-copy-account') || '';
                    const labelEl = button.querySelector('[data-copy-label]');
                    if (!accountNumber || !labelEl) return;

                    try {
                        if (navigator.clipboard && window.isSecureContext) {
                            await navigator.clipboard.writeText(accountNumber);
                        } else {
                            fallbackCopy(accountNumber);
                        }
                    } catch (e) {
                        fallbackCopy(accountNumber);
                    }

                    const originalText = 'Salin Nomor Rekening';
                    labelEl.textContent = 'Tersalin!';
                    window.setTimeout(() => {
                        labelEl.textContent = originalText;
                    }, 2200);
                });
            });
        })();
    </script>
@endif
