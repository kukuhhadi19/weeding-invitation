@php
    $giftCount = count($giftAccounts);
    $maxGifts = \App\Services\InvitationStoryGiftService::MAX_GIFT_ACCOUNTS;
    $bankProviders = \App\Services\InvitationStoryGiftService::PROVIDERS['bank'];
    $ewalletProviders = \App\Services\InvitationStoryGiftService::PROVIDERS['ewallet'];
@endphp

<div class="space-y-5">
    <!-- Section Header Card -->
    <div class="bg-white rounded-2xl border border-border p-5 sm:p-6 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-3 min-w-0">
            <div class="size-10 rounded-xl bg-primary/10 flex items-center justify-center text-primary shrink-0">
                <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20 12v10H4V12" />
                    <path d="M2 7h20v5H2z" />
                    <path d="M12 22V7" />
                    <path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z" />
                    <path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z" />
                </svg>
            </div>
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="font-bold text-base sm:text-lg text-foreground">Amplop / Hadiah Digital</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-muted text-foreground">
                        {{ $giftCount }} / {{ $maxGifts }} Rekening
                    </span>
                </div>
                <p class="text-xs text-secondary mt-0.5">
                    Tambahkan nomor rekening bank atau dompet digital (GoPay, OVO, DANA, ShopeePay) untuk tamu.
                </p>
            </div>
        </div>

        <div class="flex items-center gap-2 shrink-0 flex-wrap">
            <button
                type="button"
                wire:click="addGiftAccount('bank')"
                @disabled($giftCount >= $maxGifts)
                class="px-3.5 py-2 rounded-full bg-primary/10 text-primary hover:bg-primary hover:text-white font-bold text-xs transition-colors cursor-pointer disabled:opacity-45 disabled:cursor-not-allowed"
            >
                + Rekening Bank
            </button>
            <button
                type="button"
                wire:click="addGiftAccount('ewallet')"
                @disabled($giftCount >= $maxGifts)
                class="px-3.5 py-2 rounded-full ring-1 ring-border bg-white hover:bg-muted text-foreground font-bold text-xs transition-colors cursor-pointer disabled:opacity-45 disabled:cursor-not-allowed"
            >
                + E-Wallet
            </button>
        </div>
    </div>

    @error('giftAccounts')
        <div class="rounded-2xl bg-error/10 border border-error/30 px-4 py-3 text-xs sm:text-sm font-medium text-error">
            {{ $message }}
        </div>
    @enderror

    @if ($giftCount === 0)
        <div class="bg-white rounded-2xl border border-dashed border-border p-8 text-center space-y-3">
            <p class="font-bold text-sm text-foreground">Tidak Ada Rekening Hadiah Digital</p>
            <p class="text-xs text-secondary max-w-md mx-auto">
                Bagian Hadiah Digital tidak akan tampil pada undangan jika daftar kosong. Klik tombol di atas bila ingin menambahkan rekening bank atau e-wallet.
            </p>
        </div>
    @else
        <div class="space-y-4">
            @foreach ($giftAccounts as $index => $account)
                @php
                    $accountType = $account['type'] ?? 'bank';
                    $suggestions = $accountType === 'ewallet' ? $ewalletProviders : $bankProviders;
                @endphp

                <section
                    wire:key="gift-account-item-{{ $index }}"
                    class="bg-white rounded-2xl border border-border p-5 sm:p-6 shadow-sm space-y-4"
                >
                    <div class="flex items-center justify-between gap-3 pb-3 border-b border-border">
                        <div class="flex items-center gap-2.5">
                            <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider {{ $accountType === 'ewallet' ? 'bg-success/15 text-success' : 'bg-primary/10 text-primary' }}">
                                {{ $accountType === 'ewallet' ? 'E-Wallet' : 'Transfer Bank' }}
                            </span>
                            <h3 class="font-bold text-sm text-foreground">
                                {{ filled($account['provider'] ?? null) ? $account['provider'] : 'Akun #'.($index + 1) }}
                            </h3>
                        </div>

                        <button
                            type="button"
                            wire:click="removeGiftAccount({{ $index }})"
                            aria-label="Hapus rekening #{{ $index + 1 }}"
                            class="size-8 rounded-lg ring-1 ring-border hover:bg-error/10 hover:text-error hover:border-error/30 flex items-center justify-center text-secondary transition-colors cursor-pointer shrink-0"
                        >
                            <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 6h18" />
                                <path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6" />
                                <path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2" />
                            </svg>
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="gift_type_{{ $index }}" class="block text-xs font-semibold text-foreground mb-1.5">
                                Tipe Akun <span class="text-error">*</span>
                            </label>
                            <select
                                id="gift_type_{{ $index }}"
                                wire:model.live="giftAccounts.{{ $index }}.type"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all"
                            >
                                <option value="bank">Transfer Bank</option>
                                <option value="ewallet">Dompet Digital (E-Wallet)</option>
                            </select>
                            @error("giftAccounts.{$index}.type")
                                <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="gift_provider_{{ $index }}" class="block text-xs font-semibold text-foreground mb-1.5">
                                Nama Bank / Penyedia E-Wallet <span class="text-error">*</span>
                            </label>
                            <input
                                id="gift_provider_{{ $index }}"
                                type="text"
                                list="gift-providers-{{ $accountType }}"
                                wire:model.live.debounce.300ms="giftAccounts.{{ $index }}.provider"
                                placeholder="{{ $accountType === 'ewallet' ? 'Contoh: GoPay, OVO, DANA' : 'Contoh: Bank BCA, Bank Mandiri' }}"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all"
                            />
                            <datalist id="gift-providers-{{ $accountType }}">
                                @foreach ($suggestions as $option)
                                    <option value="{{ $option }}"></option>
                                @endforeach
                            </datalist>
                            @error("giftAccounts.{$index}.provider")
                                <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="gift_number_{{ $index }}" class="block text-xs font-semibold text-foreground mb-1.5">
                                {{ $accountType === 'ewallet' ? 'Nomor HP / ID E-Wallet' : 'Nomor Rekening' }} <span class="text-error">*</span>
                            </label>
                            <input
                                id="gift_number_{{ $index }}"
                                type="text"
                                wire:model.live.debounce.300ms="giftAccounts.{{ $index }}.account_number"
                                placeholder="{{ $accountType === 'ewallet' ? '081234567890' : '1234567890' }}"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm font-mono transition-all"
                            />
                            @error("giftAccounts.{$index}.account_number")
                                <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="gift_name_{{ $index }}" class="block text-xs font-semibold text-foreground mb-1.5">
                                Atas Nama Pemilik <span class="text-error">*</span>
                            </label>
                            <input
                                id="gift_name_{{ $index }}"
                                type="text"
                                wire:model.live.debounce.300ms="giftAccounts.{{ $index }}.account_name"
                                placeholder="Contoh: Raka Pratama"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-border bg-muted/25 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none text-sm transition-all"
                            />
                            @error("giftAccounts.{$index}.account_name")
                                <p class="text-xs text-error mt-1 font-medium">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </section>
            @endforeach
        </div>
    @endif

    <div class="flex justify-end pt-1">
        <button
            type="button"
            wire:click="saveGiftInfo"
            wire:loading.attr="disabled"
            class="px-6 py-2.5 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-sm cursor-pointer transition-colors shadow-sm shadow-primary/30 disabled:opacity-60"
        >
            <span wire:loading.remove wire:target="saveGiftInfo">Simpan Hadiah Digital</span>
            <span wire:loading wire:target="saveGiftInfo">Menyimpan Rekening...</span>
        </button>
    </div>
</div>
