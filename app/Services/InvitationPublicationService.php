<?php

namespace App\Services;

use App\Models\Invitation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class InvitationPublicationService
{
    public function __construct(
        protected SubscriptionLimitService $limitService,
        protected ThemeConfigService $themeService,
    ) {}

    /**
     * Publish an invitation so its public /{slug} endpoint becomes active (200 OK).
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function publish(Invitation $invitation, User $user): Invitation
    {
        if ((int) $invitation->user_id !== (int) $user->id) {
            throw new AuthorizationException('Anda tidak memiliki izin mempublikasikan undangan ini.');
        }

        $invitation->loadMissing('template');
        $template = $invitation->template;

        if (! $template || ! $this->themeService->isValidBladePath($template->blade_path)) {
            throw ValidationException::withMessages([
                'publication' => ['Template undangan tidak valid atau belum tersedia.'],
            ]);
        }

        if (! filled($invitation->groom_name) || ! filled($invitation->bride_name) || ! filled($invitation->slug)) {
            throw ValidationException::withMessages([
                'publication' => ['Nama kedua mempelai dan slug wajib lengkap sebelum mempublikasikan undangan.'],
            ]);
        }

        // Archived invitations consume a slot again when restored to published.
        if ($invitation->status === Invitation::STATUS_ARCHIVED && $this->limitService->hasReachedInvitationLimit($user)) {
            throw new AuthorizationException('Kuota undangan aktif Anda sudah penuh. Silakan upgrade paket untuk mempublikasikan.');
        }

        $invitation->forceFill([
            'status' => Invitation::STATUS_PUBLISHED,
            'published_at' => $invitation->published_at ?? now(),
        ])->save();

        return $invitation->refresh();
    }

    /**
     * Unpublish an invitation back to draft so public /{slug} returns 404 without data loss.
     *
     * @throws AuthorizationException
     */
    public function unpublish(Invitation $invitation, User $user): Invitation
    {
        if ((int) $invitation->user_id !== (int) $user->id) {
            throw new AuthorizationException('Anda tidak memiliki izin menarik publikasi undangan ini.');
        }

        $invitation->forceFill([
            'status' => Invitation::STATUS_DRAFT,
        ])->save();

        return $invitation->refresh();
    }

    /**
     * Generate the public invitation URL, optionally personalized for a guest via ?to=.
     */
    public function publicUrlFor(Invitation $invitation, ?string $guestName = null): string
    {
        $url = route('invitations.public', ['slug' => $invitation->slug]);
        $cleanedGuest = trim((string) $guestName);

        if ($cleanedGuest !== '') {
            return $url.'?to='.rawurlencode($cleanedGuest);
        }

        return $url;
    }

    /**
     * Provide resolved public audio URL only when music_enabled is true and URL is safe.
     */
    public function resolveMusicUrl(Invitation $invitation): ?string
    {
        if (! $invitation->music_enabled) {
            return null;
        }

        $raw = trim((string) ($invitation->music_url ?? ''));
        if ($raw === '') {
            return asset('audio/romantic-piano.wav');
        }

        if (array_key_exists($raw, InvitationDraftService::MUSIC_PRESETS)) {
            return asset($raw);
        }

        if (filter_var($raw, FILTER_VALIDATE_URL) && strtolower((string) parse_url($raw, PHP_URL_SCHEME)) === 'https') {
            return $raw;
        }

        return null;
    }

    /**
     * Non-blocking checklist hints so hosts notice missing optional modules before sharing.
     *
     * @return array<int, string>
     */
    public function completenessHints(Invitation $invitation): array
    {
        $hints = [];

        if (! $invitation->events()->active()->exists()) {
            $hints[] = 'Belum ada jadwal acara Akad/Resepsi aktif (masih memakai contoh acara).';
        }

        if (! $invitation->galleryPhotos()->exists()) {
            $hints[] = 'Galeri foto masih kosong.';
        }

        return $hints;
    }
}
