<?php

namespace App\Services;

use App\Models\Category;
use App\Models\SubscriptionTier;
use App\Models\Template;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class TemplateCatalogService
{
    public function __construct(
        protected SubscriptionLimitService $limitService,
    ) {}

    /**
     * Base query template aktif yang kategorinya juga aktif.
     *
     * @return Builder<Template>
     */
    public function visibleQuery(): Builder
    {
        return Template::with('category')
            ->active()
            ->where(function ($q): void {
                $q->whereNull('category_id')
                    ->orWhereHas('category', fn ($catQ) => $catQ->where('is_active', true));
            });
    }

    /**
     * Periksa apakah template boleh dilihat/dipratinjau oleh user saat ini.
     */
    public function isVisibleToUser(Template $template, ?User $user): bool
    {
        if ($user?->isAdmin() ?? false) {
            return true;
        }

        $template->loadMissing('category');

        return (bool) $template->is_active
            && ($template->category === null || (bool) $template->category->is_active);
    }

    /**
     * Ambil daftar template aktif untuk katalog end-user dengan filter kategori, tag tier, dan pencarian.
     *
     * @return Collection<int, Template>
     */
    public function getActiveTemplates(string $categoryFilter = 'all', string $tier = 'all', string $search = ''): Collection
    {
        $query = $this->visibleQuery()->ordered();

        if ($categoryFilter !== '' && $categoryFilter !== 'all') {
            if (ctype_digit($categoryFilter)) {
                $query->where('category_id', (int) $categoryFilter);
            } else {
                $query->whereHas('category', fn ($catQ) => $catQ->where('slug', $categoryFilter));
            }
        }

        if ($tier === 'free') {
            $query->where('is_premium', false);
        } elseif ($tier === 'premium') {
            $query->where('is_premium', true);
        }

        if (trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(function ($subQuery) use ($term): void {
                $subQuery->where('name', 'like', $term)
                    ->orWhere('slug', 'like', $term)
                    ->orWhere('template_key', 'like', $term)
                    ->orWhereHas('category', fn ($catQ) => $catQ->where('name', 'like', $term));
            });
        }

        return $query->get();
    }

    /**
     * Ambil kategori aktif beserta jumlah template aktif di dalamnya.
     *
     * @return Collection<int, Category>
     */
    public function getActiveCategories(): Collection
    {
        return Category::active()
            ->ordered()
            ->withCount(['templates' => fn ($q) => $q->where('is_active', true)])
            ->get();
    }

    /**
     * Hitung ringkasan jumlah template aktif untuk tab filter Gratis / Premium.
     *
     * @return array{total: int, free: int, premium: int}
     */
    public function getCatalogCounts(): array
    {
        $baseQuery = $this->visibleQuery();

        return [
            'total' => (clone $baseQuery)->count(),
            'free' => (clone $baseQuery)->where('is_premium', false)->count(),
            'premium' => (clone $baseQuery)->where('is_premium', true)->count(),
        ];
    }

    /**
     * Evaluasi apakah user dapat memilih template tertentu atau perlu diarahkan ke modal upgrade.
     *
     * @return array{
     *     tier: SubscriptionTier,
     *     can_use_premium: bool,
     *     limit_reached: bool,
     *     is_locked: bool,
     *     can_select: bool,
     *     lock_reason: ?string,
     *     quota: array<string, mixed>,
     * }
     */
    public function getSelectionState(User $user, Template $template): array
    {
        $quota = $this->limitService->getQuotaSummary($user);
        $canUsePremium = $this->limitService->canUseTemplate($user, true);
        $isLocked = (bool) $template->is_premium && ! $canUsePremium;
        $limitReached = (bool) ($quota['limit_reached'] ?? false);

        $lockReason = null;
        if ($isLocked) {
            $lockReason = 'premium_required';
        } elseif ($limitReached) {
            $lockReason = 'quota_reached';
        }

        return [
            'tier' => $quota['tier'],
            'can_use_premium' => $canUsePremium,
            'limit_reached' => $limitReached,
            'is_locked' => $isLocked,
            'can_select' => $lockReason === null,
            'lock_reason' => $lockReason,
            'quota' => $quota,
        ];
    }
}
