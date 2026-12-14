<?php

namespace App\Http\Controllers;

use App\Models\Invitation;
use App\Services\InvitationPublicationService;
use App\Services\SubscriptionLimitService;
use App\Services\ThemeConfigService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PublicInvitationController extends Controller
{
    /**
     * Render an actively published public wedding invitation by its unique slug.
     */
    public function __invoke(
        Request $request,
        string $slug,
        ThemeConfigService $themeService,
        SubscriptionLimitService $limitService,
        InvitationPublicationService $publicationService,
    ): View {
        $invitation = Invitation::query()
            ->where('slug', $slug)
            ->published()
            ->with([
                'template',
                'user.subscriptionTier',
                'events',
                'loveStories',
                'galleryPhotos',
            ])
            ->firstOrFail();

        $template = $invitation->template;
        if (! $template || ! $themeService->isValidBladePath($template->blade_path)) {
            abort(404, 'Undangan tidak tersedia.');
        }

        $ownerTier = $invitation->user
            ? $limitService->resolveTier($invitation->user)
            : null;
        $showWatermark = $ownerTier ? ! (bool) $ownerTier->remove_watermark : true;

        $guestParam = $request->query('to');
        $data = $invitation->toRenderData($themeService, is_string($guestParam) ? $guestParam : null);
        $musicUrl = $publicationService->resolveMusicUrl($invitation);

        $pairLabel = ($invitation->bride_nickname ?: $invitation->bride_name).' & '.($invitation->groom_nickname ?: $invitation->groom_name);
        $firstPhotoUrl = $invitation->galleryPhotos->first()?->url() ?? $template->thumbnailUrl();

        return view($template->blade_path, [
            'template' => $template,
            'invitation' => $invitation,
            'themeConfig' => $invitation->resolvedThemeConfig($themeService),
            'data' => $data,
            'isPublicView' => true,
            'showWatermark' => $showWatermark,
            'musicEnabled' => $musicUrl !== null,
            'musicUrl' => $musicUrl,
            'pageTitle' => "Undangan Pernikahan {$pairLabel}",
            'ogDescription' => "Kami mengundang Anda untuk menghadiri hari bahagia {$invitation->bride_name} & {$invitation->groom_name}.",
            'ogImage' => $firstPhotoUrl,
        ]);
    }
}
