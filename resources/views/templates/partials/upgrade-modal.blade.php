<div
    class="fixed inset-0 bg-black/65 z-[120] flex items-center justify-center p-4 backdrop-blur-sm"
    role="dialog"
    aria-modal="true"
    aria-labelledby="upgrade-modal-title"
>
    <div class="bg-white rounded-3xl w-full max-w-md overflow-hidden shadow-2xl border border-border p-6 sm:p-7 space-y-5">
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="size-11 rounded-2xl {{ $upgradeReason === 'quota_reached' ? 'bg-error/10 text-error' : 'bg-primary/10 text-primary' }} flex items-center justify-center shrink-0">
                    <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect width="18" height="11" x="3" y="11" rx="2" ry="2" />
                        <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                    </svg>
                </div>
                <div>
                    <h3 id="upgrade-modal-title" class="font-bold text-lg text-foreground leading-tight">
                        {{ $upgradeReason === 'quota_reached' ? 'Kuota Undangan Penuh' : 'Template Premium Terkunci' }}
                    </h3>
                    <p class="text-xs text-secondary mt-0.5">
                        Paket saat ini: <strong class="text-foreground">{{ $quota['tier']->name ?? 'Free' }}</strong>
                    </p>
                </div>
            </div>
            <button
                type="button"
                wire:click="closeUpgradeModal"
                aria-label="Tutup modal upgrade"
                class="size-8 rounded-full hover:bg-muted flex items-center justify-center text-secondary cursor-pointer"
            >
                <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 6 6 18" />
                    <path d="m6 6 12 12" />
                </svg>
            </button>
        </div>

        @if ($upgradeReason === 'quota_reached')
            <p class="text-sm text-secondary leading-relaxed">
                Paket <strong>{{ $quota['tier']->name ?? 'Free' }}</strong> Anda sudah mencapai batas maksimal <strong>{{ $quota['limit'] ?? 1 }} undangan aktif</strong>. Upgrade paket Anda untuk menambah kuota pembuatan undangan baru.
            </p>
        @else
            <p class="text-sm text-secondary leading-relaxed">
                Template <strong class="text-foreground">{{ $lockedTemplateName ?: 'ini' }}</strong> berlabel <strong>Premium</strong> dan hanya dapat dipilih mulai paket <strong>Basic</strong>, <strong>Premium</strong>, atau <strong>Enterprise</strong>.
            </p>
        @endif

        <div class="rounded-2xl bg-card-grey/70 border border-border p-4 text-xs text-secondary space-y-1.5">
            <p class="font-bold text-foreground">Keuntungan Upgrade Paket Berbayar:</p>
            <p>&bull; Akses penuh seluruh template Premium &amp; Adat Nusantara</p>
            <p>&bull; Hapus watermark &amp; kuota undangan aktif lebih besar</p>
            <p>&bull; Pembayaran instan via Midtrans (QRIS, VA, E-Wallet)</p>
        </div>

        <div class="flex flex-col sm:flex-row gap-2.5 pt-1">
            <button
                type="button"
                wire:click="closeUpgradeModal"
                class="flex-1 py-2.5 px-4 rounded-full ring-1 ring-border font-semibold text-sm text-foreground hover:bg-muted transition-colors cursor-pointer"
            >
                Kembali ke Katalog
            </button>
            <a
                href="{{ route('subscription.index') }}"
                wire:navigate
                class="flex-1 py-2.5 px-4 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-sm text-center transition-colors shadow-sm shadow-primary/30"
            >
                Upgrade Paket &rarr;
            </a>
        </div>
    </div>
</div>
