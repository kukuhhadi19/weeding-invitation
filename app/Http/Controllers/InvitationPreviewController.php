<?php

namespace App\Http\Controllers;

use App\Models\Invitation;
use App\Services\InvitationPublicationService;
use App\Services\SubscriptionLimitService;
use App\Services\ThemeConfigService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InvitationPreviewController extends Controller
{
    /**
     * Render the persisted invitation using strictly locked template CSS custom properties.
     */
    public function __invoke(
        Request $request,
        Invitation $invitation,
        ThemeConfigService $themeService,
        SubscriptionLimitService $limitService,
        InvitationPublicationService $publicationService,
    ): View {
        Gate::authorize('view', $invitation);

        $invitation->load('template', 'user.subscriptionTier', 'events', 'loveStories', 'galleryPhotos');
        $template = $invitation->template;

        if (! $template || ! $themeService->isValidBladePath($template->blade_path)) {
            abort(404, 'Layout template tidak ditemukan.');
        }

        $ownerTier = $invitation->user ? $limitService->resolveTier($invitation->user) : null;
        $musicUrl = $publicationService->resolveMusicUrl($invitation);

        return view($template->blade_path, [
            'template' => $template,
            'invitation' => $invitation,
            'themeConfig' => $invitation->resolvedThemeConfig($themeService),
            'data' => $invitation->toRenderData($themeService),
            'isPublicView' => false,
            'showWatermark' => $ownerTier ? ! (bool) $ownerTier->remove_watermark : true,
            'musicEnabled' => $musicUrl !== null,
            'musicUrl' => $musicUrl,
        ]);
    }
}
