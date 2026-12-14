<?php

use App\Models\Invitation;
use App\Services\InvitationPublicationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Component;

new class extends Component
{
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

        $this->statusNotice = 'Undangan /'.$published->slug.' berhasil dipublikasikan!';
    }

    public function unpublish(int $invitationId, InvitationPublicationService $publicationService): void
    {
        $this->statusNotice = null;
        $this->errorNotice = null;

        $invitation = Invitation::findOrFail($invitationId);
        Gate::authorize('update', $invitation);

        $draft = $publicationService->unpublish($invitation, Auth::user());
        $this->statusNotice = 'Publikasi /'.$draft->slug.' ditarik kembali ke Draft.';
    }

    public function with(): array
    {
        $user = Auth::user();

        return [
            'invitations' => $user
                ? $user->invitations()->with('template')->latest('updated_at')->take(6)->get()
                : collect(),
        ];
    }
}; ?>

<div>
    @if ($invitations->isNotEmpty())
        <section class="bg-white rounded-3xl border border-border p-5 sm:p-7 shadow-sm space-y-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="font-bold text-lg sm:text-xl text-foreground">Undangan Saya &amp; Status Publikasi</h2>
                    <p class="text-xs sm:text-sm text-secondary mt-0.5">
                        Aktifkan atau tarik tautan publik <code class="font-mono">/{slug}</code> kapan saja langsung dari dashboard.
                    </p>
                </div>
                <a
                    href="{{ route('invitations.index') }}"
                    wire:navigate
                    class="text-xs sm:text-sm font-bold text-primary hover:underline shrink-0"
                >
                    Kelola Semua Undangan &rarr;
                </a>
            </div>

            @if ($statusNotice)
                <div class="rounded-2xl bg-success/10 border border-success/30 px-4 py-3 text-xs sm:text-sm font-medium text-foreground">
                    {{ $statusNotice }}
                </div>
            @endif

            @if ($errorNotice)
                <div class="rounded-2xl bg-error/10 border border-error/30 px-4 py-3 text-xs sm:text-sm font-medium text-error">
                    {{ $errorNotice }}
                </div>
            @endif

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                @foreach ($invitations as $item)
                    @php
                        $isPublished = $item->status === \App\Models\Invitation::STATUS_PUBLISHED;
                        $publicUrl = route('invitations.public', ['slug' => $item->slug]);
                    @endphp

                    <article
                        wire:key="dash-inv-{{ $item->id }}"
                        class="rounded-2xl border border-border bg-card-grey/40 p-4 sm:p-5 flex flex-col gap-3"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <h3 class="font-bold text-base text-foreground truncate">
                                    {{ $item->bride_nickname ?: $item->bride_name }} &amp; {{ $item->groom_nickname ?: $item->groom_name }}
                                </h3>
                                <p class="text-xs text-secondary truncate mt-0.5">
                                    {{ $item->template?->name ?? '-' }} &bull; <span class="font-mono">/{{ $item->slug }}</span>
                                </p>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider shrink-0 {{ $isPublished ? 'bg-success/15 text-success' : 'bg-warning/25 text-foreground' }}">
                                {{ $isPublished ? 'Terpublikasi' : 'Draft' }}
                            </span>
                        </div>

                        <div class="mt-auto pt-3 border-t border-border flex flex-wrap items-center gap-2">
                            @if ($isPublished)
                                <button
                                    type="button"
                                    wire:click="unpublish({{ $item->id }})"
                                    class="px-3.5 py-1.5 rounded-full ring-1 ring-border bg-white hover:bg-muted text-foreground font-semibold text-xs cursor-pointer transition-colors"
                                >
                                    Unpublish
                                </button>
                                <a
                                    href="{{ $publicUrl }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="px-3.5 py-1.5 rounded-full bg-success/15 text-success hover:bg-success hover:text-white font-bold text-xs transition-colors"
                                >
                                    Buka Publik
                                </a>
                            @else
                                <button
                                    type="button"
                                    wire:click="publish({{ $item->id }})"
                                    class="px-4 py-1.5 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-xs cursor-pointer transition-colors"
                                >
                                    Publish
                                </button>
                            @endif

                            <a
                                href="{{ route('invitations.edit', $item) }}"
                                wire:navigate
                                class="ml-auto px-3.5 py-1.5 rounded-full ring-1 ring-border bg-white hover:bg-muted text-xs font-semibold text-foreground transition-colors"
                            >
                                Edit
                            </a>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif
</div>
