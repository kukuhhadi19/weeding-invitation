<?php

use App\Models\Template;
use App\Services\SubscriptionLimitService;
use App\Services\TemplateCatalogService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.fullscreen')] #[Title('Pratinjau Template — NikahDigital')] class extends Component
{
    public Template $template;

    #[Url(as: 'viewport')]
    public string $previewViewport = 'desktop';

    public bool $showUpgradeModal = false;

    public string $upgradeReason = 'premium_required';

    public string $lockedTemplateName = '';

    public function mount(Template $template, TemplateCatalogService $catalogService): void
    {
        if (! $catalogService->isVisibleToUser($template, Auth::user())) {
            abort(404, 'Template tidak ditemukan atau sedang nonaktif.');
        }

        $this->template = $template->loadMissing('category');

        if (! in_array($this->previewViewport, ['desktop', 'mobile'], true)) {
            $this->previewViewport = 'desktop';
        }
    }

    public function selectTemplate(int $templateId, TemplateCatalogService $catalogService): void
    {
        $template = $catalogService->visibleQuery()->findOrFail($templateId);
        $user = Auth::user();
        $state = $catalogService->getSelectionState($user, $template);

        if (! $state['can_select']) {
            $this->upgradeReason = $state['lock_reason'] ?? 'premium_required';
            $this->lockedTemplateName = $template->name;
            $this->showUpgradeModal = true;

            return;
        }

        $this->redirect(route('invitations.create', ['template' => $template->slug]), navigate: true);
    }

    public function closeUpgradeModal(): void
    {
        $this->showUpgradeModal = false;
        $this->lockedTemplateName = '';
    }

    public function with(SubscriptionLimitService $limitService): array
    {
        $user = Auth::user();

        return [
            'quota' => $limitService->getQuotaSummary($user),
            'canUsePremium' => $limitService->canUseTemplate($user, true),
        ];
    }
}; ?>

<div>
    @include('templates.partials.viewport-preview-stage', [
        'previewTemplate' => $template,
        'previewViewport' => $previewViewport,
        'canUsePremium' => $canUsePremium,
        'standalone' => true,
    ])

    @if ($showUpgradeModal)
        @include('templates.partials.upgrade-modal', [
            'upgradeReason' => $upgradeReason,
            'lockedTemplateName' => $lockedTemplateName,
            'quota' => $quota,
        ])
    @endif
</div>
