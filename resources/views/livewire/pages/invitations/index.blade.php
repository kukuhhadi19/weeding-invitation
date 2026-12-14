<?php

use App\Models\Invitation;
use App\Services\InvitationPublicationService;
use App\Services\SubscriptionLimitService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public ?int $confirmingDeleteId = null;

    public ?string $statusNotice = null;

    public ?string $errorNotice = null;

    public function publish(int $invitationId, InvitationPublicationService $publicationService): void
    {
        $this->statusNotice = null;
        $this->errorNotice = null;

        $invitation = Invitation::findOrFail($invitationId);
        Gate::authorize('update', $invitation);

        try {
            $published = $publicationService->publish($invitation, Auth::user());
        } catch (ValidationException $exception) {
            $this->errorNotice = collect($exception->errors())->flatten()->first();

            return;
        }

        $this->statusNotice = 'Undangan /'.$published->slug.' berhasil dipublikasikan dan kini dapat diakses tamu.';
    }

    public function unpublish(int $invitationId, InvitationPublicationService $publicationService): void
    {
        $this->statusNotice = null;
        $this->errorNotice = null;

        $invitation = Invitation::findOrFail($invitationId);
        Gate::authorize('update', $invitation);

        $draft = $publicationService->unpublish($invitation, Auth::user());
        $this->statusNotice = 'Publikasi /'.$draft->slug.' ditarik ke Draft (tautan publik dinonaktifkan).';
    }

    public function confirmDelete(int $invitationId): void
    {
        $invitation = Invitation::findOrFail($invitationId);
        Gate::authorize('delete', $invitation);

        $this->confirmingDeleteId = $invitation->id;
    }

    public function cancelDelete(): void
    {
        $this->confirmingDeleteId = null;
    }

    public function deleteInvitation(): void
    {
        if (! $this->confirmingDeleteId) {
            return;
        }

        $invitation = Invitation::findOrFail($this->confirmingDeleteId);
        Gate::authorize('delete', $invitation);

        $pairName = ($invitation->bride_nickname ?: $invitation->bride_name).' & '.($invitation->groom_nickname ?: $invitation->groom_name);
        $invitation->delete();

        $this->confirmingDeleteId = null;
        $this->statusNotice = "Draft undangan \"{$pairName}\" berhasil dihapus.";
    }

    public function with(SubscriptionLimitService $limitService): array
    {
        $user = Auth::user();

        return [
            'invitations' => $user->invitations()
                ->with('template.category')
                ->latest('updated_at')
                ->get(),
            'quota' => $limitService->getQuotaSummary($user),
        ];
    }
}; ?>

<div>
    <x-slot name="header">
        Undangan Saya
    </x-slot>

    <x-slot name="subtitle">
        Kelola draft undangan pernikahan Anda, lanjutkan pengeditan, atau pantau kuota paket aktif.
    </x-slot>

    <div class="flex flex-col gap-6">
        <!-- Top Quota & Action Summary -->
        <section class="bg-foreground rounded-3xl p-6 sm:p-8 flex flex-col lg:flex-row lg:items-center justify-between gap-6 text-white shadow-lg">
            <div class="space-y-2 max-w-2xl">
                <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/20 text-xs font-semibold">
                    <span class="size-2 rounded-full {{ $quota['limit_reached'] ? 'bg-error' : 'bg-success' }}"></span>
                    Paket {{ $quota['tier']->name }} &bull;
                    {{ $quota['is_unlimited'] ? $quota['used'].' Undangan (Unlimited)' : $quota['used'].'/'.$quota['limit'].' Undangan Aktif' }}
                </span>
                <h2 class="text-2xl sm:text-3xl font-bold leading-tight">
                    Daftar Undangan Pernikahan Anda
                </h2>
                <p class="text-sm text-white/75 leading-relaxed">
                    Semua draft tersimpan otomatis setiap 30 detik saat Anda mengedit dan menggunakan desain template terkunci pilihan Anda.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3 shrink-0">
                @if ($quota['limit_reached'])
                    <a
                        href="{{ route('subscription.index') }}"
                        wire:navigate
                        class="px-6 py-3 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-sm transition-colors shadow-lg shadow-primary/30"
                    >
                        Kuota Penuh &mdash; Upgrade Paket &rarr;
                    </a>
                @else
                    <a
                        href="{{ route('templates.index') }}"
                        wire:navigate
                        class="px-6 py-3 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-sm transition-colors shadow-lg shadow-primary/30 inline-flex items-center gap-2"
                    >
                        <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M5 12h14" />
                            <path d="M12 5v14" />
                        </svg>
                        Buat Undangan Baru
                    </a>
                @endif
            </div>
        </section>

        @if ($statusNotice)
            <div class="rounded-2xl bg-success/10 border border-success/30 px-5 py-3.5 text-sm font-medium text-foreground flex items-center justify-between gap-3">
                <span>{{ $statusNotice }}</span>
                <button type="button" wire:click="$set('statusNotice', null)" class="text-xs font-bold text-secondary hover:text-foreground cursor-pointer">Tutup</button>
            </div>
        @endif

        @if ($errorNotice)
            <div class="rounded-2xl bg-error/10 border border-error/30 px-5 py-3.5 text-sm font-medium text-error flex items-center justify-between gap-3">
                <span>{{ $errorNotice }}</span>
                <button type="button" wire:click="$set('errorNotice', null)" class="text-xs font-bold hover:underline cursor-pointer">Tutup</button>
            </div>
        @endif

        <!-- Invitations Grid -->
        <section class="bg-white rounded-3xl border border-border p-5 sm:p-7 shadow-sm">
            @if ($invitations->isEmpty())
                <div class="rounded-3xl border border-dashed border-border bg-card-grey/30 p-12 text-center flex flex-col items-center">
                    <div class="size-16 rounded-full bg-muted flex items-center justify-center text-secondary mb-4">
                        <svg class="size-7" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect width="20" height="16" x="2" y="4" rx="2" />
                            <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7" />
                        </svg>
                    </div>
                    <h3 class="font-bold text-lg text-foreground">Belum Ada Draft Undangan</h3>
                    <p class="text-sm text-secondary mt-1 max-w-md">
                        Mulai dengan memilih template dari katalog untuk membuat draft undangan digital pertama Anda.
                    </p>
                    <a
                        href="{{ route('templates.index') }}"
                        wire:navigate
                        class="mt-5 px-6 py-2.5 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-sm transition-colors"
                    >
                        Jelajahi Katalog Template
                    </a>
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
                    @foreach ($invitations as $item)
                        @php
                            $cfg = $item->resolvedThemeConfig();
                        @endphp

                        <article
                            wire:key="user-invitation-{{ $item->id }}"
                            class="rounded-2xl border border-border bg-white overflow-hidden hover:border-primary/40 hover:shadow-lg transition-all flex flex-col"
                        >
                            <!-- Locked Theme Color Strip -->
                            <div class="h-2.5 w-full flex" aria-hidden="true">
                                <span class="flex-1" style="background-color: {{ $cfg['primaryColor'] }};"></span>
                                <span class="flex-1" style="background-color: {{ $cfg['secondaryColor'] }};"></span>
                                <span class="flex-1" style="background-color: {{ $cfg['accentColor'] }};"></span>
                            </div>

                            <div class="p-5 flex-1 flex flex-col gap-4">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <span class="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider {{ $item->status === 'published' ? 'bg-success/15 text-success' : 'bg-warning/25 text-foreground' }}">
                                            {{ $item->status === 'published' ? 'Terpublikasi' : 'Draft' }}
                                        </span>
                                        <h3 class="font-bold text-lg text-foreground mt-2 truncate">
                                            {{ $item->bride_nickname ?: $item->bride_name }} &amp; {{ $item->groom_nickname ?: $item->groom_name }}
                                        </h3>
                                        <p class="text-xs text-secondary truncate mt-0.5">
                                            {{ $item->bride_name }} &amp; {{ $item->groom_name }}
                                        </p>
                                    </div>
                                </div>

                                <div class="rounded-xl bg-card-grey/60 border border-border p-3 space-y-1.5 text-xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-secondary">Template</span>
                                        <span class="font-semibold text-foreground truncate">{{ $item->template?->name ?? '-' }}</span>
                                    </div>
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-secondary">Slug URL</span>
                                        @if ($item->status === \App\Models\Invitation::STATUS_PUBLISHED)
                                            <a
                                                href="{{ route('invitations.public', ['slug' => $item->slug]) }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="font-mono font-bold text-primary hover:underline truncate"
                                            >
                                                /{{ $item->slug }}
                                            </a>
                                        @else
                                            <span class="font-mono text-secondary truncate">/{{ $item->slug }} (Draft)</span>
                                        @endif
                                    </div>
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-secondary">Terakhir Disimpan</span>
                                        <span class="font-medium text-foreground">
                                            {{ ($item->last_autosaved_at ?? $item->updated_at)?->diffForHumans() }}
                                        </span>
                                    </div>
                                </div>

                                <div class="mt-auto pt-3 border-t border-border flex flex-wrap items-center gap-2">
                                    @if ($item->status === \App\Models\Invitation::STATUS_PUBLISHED)
                                        <button
                                            type="button"
                                            wire:click="unpublish({{ $item->id }})"
                                            class="px-3.5 py-2 rounded-full ring-1 ring-border bg-white hover:bg-muted text-xs font-semibold text-foreground transition-colors cursor-pointer"
                                        >
                                            Unpublish
                                        </button>
                                        <a
                                            href="{{ route('invitations.public', ['slug' => $item->slug]) }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="px-3.5 py-2 rounded-full bg-success/15 text-success hover:bg-success hover:text-white text-xs font-bold transition-colors"
                                        >
                                            Lihat Publik
                                        </a>
                                    @else
                                        <button
                                            type="button"
                                            wire:click="publish({{ $item->id }})"
                                            class="px-4 py-2 rounded-full bg-success hover:opacity-90 text-white font-bold text-xs transition-opacity cursor-pointer"
                                        >
                                            Publish
                                        </button>
                                    @endif

                                    <a
                                        href="{{ route('invitations.edit', $item) }}"
                                        wire:navigate
                                        class="flex-1 py-2 px-4 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-xs text-center transition-colors"
                                    >
                                        Edit Draft
                                    </a>
                                    <a
                                        href="{{ route('invitations.render', $item) }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="px-3.5 py-2 rounded-full ring-1 ring-border hover:bg-muted text-xs font-semibold text-foreground transition-colors"
                                    >
                                        Pratinjau
                                    </a>
                                    <button
                                        type="button"
                                        wire:click="confirmDelete({{ $item->id }})"
                                        aria-label="Hapus draft {{ $item->slug }}"
                                        class="size-8 rounded-full ring-1 ring-border hover:bg-error/10 hover:text-error hover:border-error/30 flex items-center justify-center text-secondary transition-colors cursor-pointer shrink-0"
                                    >
                                        <svg class="size-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M3 6h18" />
                                            <path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6" />
                                            <path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    <!-- Confirm Delete Modal -->
    @if ($confirmingDeleteId)
        <div class="fixed inset-0 bg-black/60 z-[110] flex items-center justify-center p-4 backdrop-blur-sm" role="dialog" aria-modal="true">
            <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-border space-y-4">
                <h3 class="font-bold text-lg text-foreground">Hapus Draft Undangan?</h3>
                <p class="text-sm text-secondary leading-relaxed">
                    Draft undangan yang dihapus tidak dapat dikembalikan dan kuota slot aktif Anda akan dibebaskan kembali.
                </p>
                <div class="flex items-center justify-end gap-2.5 pt-2">
                    <button
                        type="button"
                        wire:click="cancelDelete"
                        class="px-4 py-2 rounded-full ring-1 ring-border text-xs font-semibold text-foreground hover:bg-muted cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        wire:click="deleteInvitation"
                        class="px-5 py-2 rounded-full bg-error hover:opacity-90 text-white text-xs font-bold cursor-pointer"
                    >
                        Ya, Hapus Draft
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
