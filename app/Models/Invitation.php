<?php

namespace App\Models;

use App\Services\InvitationEventService;
use App\Services\InvitationStoryGiftService;
use App\Services\ThemeConfigService;
use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'user_id',
        'template_id',
        'slug',
        'status',
        'groom_name',
        'groom_nickname',
        'groom_parents',
        'bride_name',
        'bride_nickname',
        'bride_parents',
        'couple_story_intro',
        'gift_info',
        'music_enabled',
        'music_url',
        'wishes_auto_approve',
        'last_autosaved_at',
        'published_at',
    ];

    protected static function booted(): void
    {
        static::deleting(function (Invitation $invitation): void {
            $invitation->galleryPhotos()->get()->each(function (GalleryPhoto $photo): void {
                if (filled($photo->photo_path) && Storage::disk('public')->exists($photo->photo_path)) {
                    Storage::disk('public')->delete($photo->photo_path);
                }
            });
        });
    }

    protected function casts(): array
    {
        return [
            'gift_info' => 'array',
            'music_enabled' => 'boolean',
            'wishes_auto_approve' => 'boolean',
            'last_autosaved_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class)->ordered();
    }

    public function loveStories(): HasMany
    {
        return $this->hasMany(LoveStory::class)->ordered();
    }

    public function galleryPhotos(): HasMany
    {
        return $this->hasMany(GalleryPhoto::class)->ordered();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', '!=', self::STATUS_ARCHIVED);
    }

    public function scopeDraft(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_DRAFT);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    /**
     * Resolve locked visual themeConfig solely from the linked template.
     *
     * @return array<string, string>
     */
    public function resolvedThemeConfig(?ThemeConfigService $themeService = null): array
    {
        $service = $themeService ?? app(ThemeConfigService::class);
        $this->loadMissing('template');

        return $service->resolveForRender($this->template?->theme_config ?? []);
    }

    /**
     * Build template rendering data using persisted couple fields and Issue #9-#13 fallbacks.
     *
     * @return array<string, mixed>
     */
    public function toRenderData(?ThemeConfigService $themeService = null, ?string $guestName = null): array
    {
        $service = $themeService ?? app(ThemeConfigService::class);
        $eventService = app(InvitationEventService::class);
        $storyGiftService = app(InvitationStoryGiftService::class);
        $fallback = $service->dummyInvitationData();
        $eventPayload = $eventService->buildRenderPayload($this, $fallback);
        $storyGiftPayload = $storyGiftService->buildRenderPayload($this, $fallback);

        $sanitizedGuest = Str::limit(trim(strip_tags((string) $guestName)), 80, '');

        return array_merge($fallback, [
            'guest_name' => $sanitizedGuest !== '' ? $sanitizedGuest : $fallback['guest_name'],
            'groom_name' => $this->groom_name ?: $fallback['groom_name'],
            'groom_nickname' => filled($this->groom_nickname) ? $this->groom_nickname : $this->groom_name,
            'bride_name' => $this->bride_name ?: $fallback['bride_name'],
            'bride_nickname' => filled($this->bride_nickname) ? $this->bride_nickname : $this->bride_name,
            'groom_parents' => filled($this->groom_parents) ? $this->groom_parents : $fallback['groom_parents'],
            'bride_parents' => filled($this->bride_parents) ? $this->bride_parents : $fallback['bride_parents'],
            'quote' => filled($this->couple_story_intro) ? $this->couple_story_intro : $fallback['quote'],
            'events' => $eventPayload['events'],
            'primary_event_date' => $eventPayload['primary_event_date'],
            'primary_event_location' => $eventPayload['primary_event_location'],
            'countdown' => $eventPayload['countdown'],
            'love_story' => $storyGiftPayload['love_story'],
            'gift_info' => $storyGiftPayload['gift_info'],
            'gallery' => $this->galleryPhotos()
                ->ordered()
                ->get()
                ->map(fn (GalleryPhoto $photo): array => [
                    'url' => $photo->url(),
                    'caption' => $photo->caption,
                    'sort_order' => $photo->sort_order,
                ])
                ->all(),
        ]);
    }
}
