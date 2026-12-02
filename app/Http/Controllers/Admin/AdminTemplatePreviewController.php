<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Template;
use App\Services\ThemeConfigService;
use Illuminate\Contracts\View\View;

class AdminTemplatePreviewController extends Controller
{
    /**
     * Render the requested template using locked themeConfig and sample Indonesian wedding data.
     */
    public function __invoke(Template $template, ThemeConfigService $themeService): View
    {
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
