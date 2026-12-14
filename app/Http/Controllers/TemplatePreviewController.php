<?php

namespace App\Http\Controllers;

use App\Models\Template;
use App\Services\TemplateCatalogService;
use App\Services\ThemeConfigService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class TemplatePreviewController extends Controller
{
    /**
     * Render layout template aktif dengan konfigurasi themeConfig terkunci dan data contoh pernikahan.
     */
    public function __invoke(
        Request $request,
        Template $template,
        ThemeConfigService $themeService,
        TemplateCatalogService $catalogService,
    ): View {
        if (! $catalogService->isVisibleToUser($template, $request->user())) {
            abort(404, 'Template tidak ditemukan atau sedang nonaktif.');
        }

        if (! $themeService->isValidBladePath($template->blade_path)) {
            abort(404, 'Layout template tidak ditemukan.');
        }

        return view($template->blade_path, [
            'template' => $template,
            'themeConfig' => $template->theme_config,
            'data' => $themeService->dummyInvitationData(),
        ]);
    }
}
