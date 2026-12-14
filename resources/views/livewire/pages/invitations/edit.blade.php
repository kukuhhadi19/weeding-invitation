<?php

use App\Models\GalleryPhoto;
use App\Models\Invitation;
use App\Services\GalleryPhotoService;
use App\Services\InvitationDraftService;
use App\Services\InvitationEventService;
use App\Services\InvitationPublicationService;
use App\Services\InvitationStoryGiftService;
use App\Services\SubscriptionLimitService;
use App\Services\ThemeConfigService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.fullscreen')] #[Title('Editor Undangan — NikahDigital')] class extends Component
{
    use WithFileUploads;

    public Invitation $invitation;

    #[Url(as: 'section')]
    public string $activeSection = 'couple';

    public string $groom_name = '';

    public string $groom_nickname = '';

    public string $groom_parents = '';

    public string $bride_name = '';

    public string $bride_nickname = '';

    public string $bride_parents = '';

    public string $couple_story_intro = '';

    public string $slug = '';

    public bool $music_enabled = false;

    public string $music_url = 'audio/romantic-piano.wav';

    /** @var array<string, array<string, mixed>> */
    public array $events = [];

    /** @var array<int, array<string, mixed>> */
    public array $loveStories = [];

    /** @var array<int, array<string, mixed>> */
    public array $giftAccounts = [];

    /** @var array<int, mixed> */
    public array $photoUploads = [];

    public bool $hasUnsavedChanges = false;

    public bool $eventsDirty = false;

    public bool $storiesDirty = false;

    public bool $giftDirty = false;

    public string $previewViewport = 'mobile';

    public int $previewRevision = 1;

    public ?string $lastSavedAtLabel = null;

    public ?string $saveNotice = null;

    public ?string $saveError = null;

    public function mount(
        Invitation $invitation,
        InvitationEventService $eventService,
        InvitationStoryGiftService $storyGiftService,
    ): void {
        Gate::authorize('update', $invitation);

        $this->invitation = $invitation->loadMissing('template.category', 'events', 'loveStories');
        $this->groom_name = (string) $invitation->groom_name;
        $this->groom_nickname = (string) ($invitation->groom_nickname ?? '');
        $this->groom_parents = (string) ($invitation->groom_parents ?? '');
        $this->bride_name = (string) $invitation->bride_name;
        $this->bride_nickname = (string) ($invitation->bride_nickname ?? '');
        $this->bride_parents = (string) ($invitation->bride_parents ?? '');
        $this->couple_story_intro = (string) ($invitation->couple_story_intro ?? '');
        $this->slug = (string) $invitation->slug;
        $this->music_enabled = (bool) $invitation->music_enabled;
        $this->music_url = (string) ($invitation->music_url ?: 'audio/romantic-piano.wav');
        $this->events = $eventService->editorStateFor($this->invitation);
        $this->loveStories = $storyGiftService->loveStoryEditorState($this->invitation);
        $this->giftAccounts = $storyGiftService->giftEditorState($this->invitation);
        $this->lastSavedAtLabel = $invitation->last_autosaved_at?->format('H:i:s');

        if (! in_array($this->activeSection, ['couple', 'events', 'stories', 'gift', 'gallery'], true)) {
            $this->activeSection = 'couple';
        }
    }

    public function setSection(string $section): void
    {
        $this->activeSection = in_array($section, ['couple', 'events', 'stories', 'gift', 'gallery'], true) ? $section : 'couple';
    }

    public function updatedPhotoUploads(): void
    {
        $this->uploadGalleryPhotos(app(GalleryPhotoService::class));
    }

    public function uploadGalleryPhotos(GalleryPhotoService $galleryService): void
    {
        Gate::authorize('update', $this->invitation);

        if (empty($this->photoUploads)) {
            return;
        }

        $this->resetValidation();
        $this->saveError = null;

        try {
            $uploaded = $galleryService->uploadPhotos(Auth::user(), $this->invitation, $this->photoUploads);
        } catch (ValidationException $exception) {
            $this->photoUploads = [];
            $this->setErrorBag($exception->validator->errors());

            return;
        }

        $this->photoUploads = [];
        $this->invitation = $this->invitation->refresh()->loadMissing('template.category', 'events', 'loveStories', 'galleryPhotos');
        $this->previewRevision++;
        $this->lastSavedAtLabel = $this->invitation->last_autosaved_at?->format('H:i:s') ?? now()->format('H:i:s');
        $this->saveNotice = $uploaded->count().' foto berhasil dioptimasi ke WebP & disimpan.';
    }

    /**
     * @param  array<int, int|string>  $orderedIds
     */
    public function reorderGalleryPhotos(array $orderedIds, GalleryPhotoService $galleryService): void
    {
        Gate::authorize('update', $this->invitation);

        $galleryService->reorderPhotos($this->invitation, $orderedIds);
        $this->invitation = $this->invitation->refresh()->loadMissing('template.category', 'events', 'loveStories', 'galleryPhotos');
        $this->previewRevision++;
        $this->lastSavedAtLabel = $this->invitation->last_autosaved_at?->format('H:i:s') ?? now()->format('H:i:s');
        $this->saveNotice = 'Urutan foto galeri berhasil diperbarui.';
    }

    public function moveGalleryPhotoUp(int $photoId, GalleryPhotoService $galleryService): void
    {
        $ids = $this->invitation->galleryPhotos()->ordered()->pluck('id')->all();
        $pos = array_search($photoId, $ids, true);

        if ($pos === false || $pos <= 0) {
            return;
        }

        [$ids[$pos - 1], $ids[$pos]] = [$ids[$pos], $ids[$pos - 1]];
        $this->reorderGalleryPhotos($ids, $galleryService);
    }

    public function moveGalleryPhotoDown(int $photoId, GalleryPhotoService $galleryService): void
    {
        $ids = $this->invitation->galleryPhotos()->ordered()->pluck('id')->all();
        $pos = array_search($photoId, $ids, true);

        if ($pos === false || $pos >= count($ids) - 1) {
            return;
        }

        [$ids[$pos], $ids[$pos + 1]] = [$ids[$pos + 1], $ids[$pos]];
        $this->reorderGalleryPhotos($ids, $galleryService);
    }

    public function updatePhotoCaption(int $photoId, ?string $caption, GalleryPhotoService $galleryService): void
    {
        Gate::authorize('update', $this->invitation);

        $photo = GalleryPhoto::where('invitation_id', $this->invitation->id)->findOrFail($photoId);
        $this->resetValidation('caption');

        try {
            $galleryService->updateCaption($photo, $caption);
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());

            return;
        }

        $this->invitation = $this->invitation->refresh()->loadMissing('template.category', 'events', 'loveStories', 'galleryPhotos');
        $this->previewRevision++;
        $this->saveNotice = 'Keterangan foto berhasil diperbarui.';
    }

    public function deleteGalleryPhoto(int $photoId, GalleryPhotoService $galleryService): void
    {
        Gate::authorize('update', $this->invitation);

        $photo = GalleryPhoto::where('invitation_id', $this->invitation->id)->findOrFail($photoId);
        $galleryService->deletePhoto($photo);

        $this->invitation = $this->invitation->refresh()->loadMissing('template.category', 'events', 'loveStories', 'galleryPhotos');
        $this->previewRevision++;
        $this->lastSavedAtLabel = $this->invitation->last_autosaved_at?->format('H:i:s') ?? now()->format('H:i:s');
        $this->saveNotice = 'Foto galeri berhasil dihapus.';
    }

    public function updated(string $propertyName): void
    {
        $trackedFields = [
            'groom_name',
            'groom_nickname',
            'groom_parents',
            'bride_name',
            'bride_nickname',
            'bride_parents',
            'couple_story_intro',
            'slug',
            'music_enabled',
            'music_url',
        ];

        if (str_starts_with($propertyName, 'events.')) {
            $this->eventsDirty = true;
            $this->hasUnsavedChanges = true;
            $this->saveNotice = null;
            $this->saveError = null;

            return;
        }

        if (str_starts_with($propertyName, 'loveStories.')) {
            $this->storiesDirty = true;
            $this->hasUnsavedChanges = true;
            $this->saveNotice = null;
            $this->saveError = null;

            return;
        }

        if (str_starts_with($propertyName, 'giftAccounts.')) {
            if (preg_match('/^giftAccounts\.(\d+)\.type$/', $propertyName, $matches)) {
                $idx = (int) $matches[1];
                $newType = $this->giftAccounts[$idx]['type'] ?? 'bank';
                $currentProvider = trim((string) ($this->giftAccounts[$idx]['provider'] ?? ''));

                if ($newType === 'ewallet' && ($currentProvider === '' || $currentProvider === 'Bank BCA')) {
                    $this->giftAccounts[$idx]['provider'] = 'GoPay';
                } elseif ($newType === 'bank' && ($currentProvider === '' || $currentProvider === 'GoPay')) {
                    $this->giftAccounts[$idx]['provider'] = 'Bank BCA';
                }
            }

            $this->giftDirty = true;
            $this->hasUnsavedChanges = true;
            $this->saveNotice = null;
            $this->saveError = null;

            return;
        }

        if (in_array($propertyName, $trackedFields, true)) {
            $this->hasUnsavedChanges = true;
            $this->saveNotice = null;
            $this->saveError = null;
        }
    }

    public function addLoveStory(): void
    {
        Gate::authorize('update', $this->invitation);

        if (count($this->loveStories) >= InvitationStoryGiftService::MAX_LOVE_STORIES) {
            return;
        }

        $this->loveStories[] = [
            'title' => '',
            'story_date' => '',
            'description' => '',
            'sort_order' => count($this->loveStories),
        ];

        $this->storiesDirty = true;
        $this->hasUnsavedChanges = true;
        $this->saveNotice = null;
        $this->saveError = null;
    }

    public function removeLoveStory(int $index): void
    {
        Gate::authorize('update', $this->invitation);

        if (count($this->loveStories) <= InvitationStoryGiftService::MIN_LOVE_STORIES) {
            $this->addError('loveStories', 'Timeline Kisah Cinta minimal harus memiliki 1 cerita.');

            return;
        }

        if (! array_key_exists($index, $this->loveStories)) {
            return;
        }

        unset($this->loveStories[$index]);
        $this->resequenceLoveStories();
    }

    public function moveLoveStoryUp(int $index): void
    {
        Gate::authorize('update', $this->invitation);

        if ($index <= 0 || ! isset($this->loveStories[$index], $this->loveStories[$index - 1])) {
            return;
        }

        [$this->loveStories[$index - 1], $this->loveStories[$index]] = [$this->loveStories[$index], $this->loveStories[$index - 1]];
        $this->resequenceLoveStories();
    }

    public function moveLoveStoryDown(int $index): void
    {
        Gate::authorize('update', $this->invitation);

        if (! isset($this->loveStories[$index], $this->loveStories[$index + 1])) {
            return;
        }

        [$this->loveStories[$index], $this->loveStories[$index + 1]] = [$this->loveStories[$index + 1], $this->loveStories[$index]];
        $this->resequenceLoveStories();
    }

    protected function resequenceLoveStories(): void
    {
        $this->loveStories = array_values(array_map(function (array $story, int $i): array {
            $story['sort_order'] = $i;

            return $story;
        }, $this->loveStories, array_keys($this->loveStories)));

        $this->storiesDirty = true;
        $this->hasUnsavedChanges = true;
        $this->saveNotice = null;
        $this->saveError = null;
    }

    public function saveLoveStories(InvitationStoryGiftService $storyGiftService): void
    {
        Gate::authorize('update', $this->invitation);

        $this->resetValidation();
        $this->saveError = null;

        $storyGiftService->syncLoveStories($this->invitation, $this->loveStories);

        $this->invitation = $this->invitation->refresh()->loadMissing('template.category', 'events', 'loveStories');
        $this->loveStories = $storyGiftService->loveStoryEditorState($this->invitation);
        $this->storiesDirty = false;
        $this->hasUnsavedChanges = false;
        $this->previewRevision++;
        $this->lastSavedAtLabel = $this->invitation->last_autosaved_at?->format('H:i:s') ?? now()->format('H:i:s');
        $this->saveNotice = "Timeline Kisah Cinta berhasil disimpan pukul {$this->lastSavedAtLabel}";
    }

    public function addGiftAccount(string $type = 'bank'): void
    {
        Gate::authorize('update', $this->invitation);

        if (count($this->giftAccounts) >= InvitationStoryGiftService::MAX_GIFT_ACCOUNTS) {
            return;
        }

        $safeType = $type === InvitationStoryGiftService::TYPE_EWALLET
            ? InvitationStoryGiftService::TYPE_EWALLET
            : InvitationStoryGiftService::TYPE_BANK;

        $this->giftAccounts[] = [
            'type' => $safeType,
            'provider' => $safeType === InvitationStoryGiftService::TYPE_EWALLET ? 'GoPay' : 'Bank BCA',
            'account_number' => '',
            'account_name' => '',
        ];

        $this->giftDirty = true;
        $this->hasUnsavedChanges = true;
        $this->saveNotice = null;
        $this->saveError = null;
    }

    public function removeGiftAccount(int $index): void
    {
        Gate::authorize('update', $this->invitation);

        if (! array_key_exists($index, $this->giftAccounts)) {
            return;
        }

        unset($this->giftAccounts[$index]);
        $this->giftAccounts = array_values($this->giftAccounts);
        $this->giftDirty = true;
        $this->hasUnsavedChanges = true;
        $this->saveNotice = null;
        $this->saveError = null;
    }

    public function saveGiftInfo(InvitationStoryGiftService $storyGiftService): void
    {
        Gate::authorize('update', $this->invitation);

        $this->resetValidation();
        $this->saveError = null;

        $storyGiftService->syncGiftInfo($this->invitation, $this->giftAccounts);

        $this->invitation = $this->invitation->refresh()->loadMissing('template.category', 'events', 'loveStories');
        $this->giftAccounts = $storyGiftService->giftEditorState($this->invitation);
        $this->giftDirty = false;
        $this->hasUnsavedChanges = false;
        $this->previewRevision++;
        $this->lastSavedAtLabel = $this->invitation->last_autosaved_at?->format('H:i:s') ?? now()->format('H:i:s');
        $this->saveNotice = "Info Hadiah Digital berhasil disimpan pukul {$this->lastSavedAtLabel}";
    }

    public function togglePublication(InvitationPublicationService $publicationService): void
    {
        Gate::authorize('update', $this->invitation);

        $this->saveError = null;
        $this->saveNotice = null;

        try {
            if ($this->invitation->status === Invitation::STATUS_PUBLISHED) {
                $this->invitation = $publicationService->unpublish($this->invitation, Auth::user())
                    ->loadMissing('template.category', 'events', 'loveStories', 'galleryPhotos');
                $this->saveNotice = 'Undangan ditarik kembali ke status Draft (tautan publik dinonaktifkan).';
            } else {
                $this->invitation = $publicationService->publish($this->invitation, Auth::user())
                    ->loadMissing('template.category', 'events', 'loveStories', 'galleryPhotos');
                $this->saveNotice = 'Undangan berhasil dipublikasikan di /'.$this->invitation->slug;
            }
        } catch (ValidationException $exception) {
            $this->saveError = collect($exception->errors())->flatten()->first();
        }
    }

    public function saveDraft(
        InvitationDraftService $draftService,
        InvitationEventService $eventService,
        InvitationStoryGiftService $storyGiftService,
    ): void {
        Gate::authorize('update', $this->invitation);

        $this->persistChanges($draftService, $eventService, $storyGiftService, isAutoSave: false);
    }

    public function saveEvents(InvitationEventService $eventService): void
    {
        Gate::authorize('update', $this->invitation);

        $this->resetValidation();
        $this->saveError = null;

        $eventService->syncEvents($this->invitation, $this->events);
        $this->invitation->forceFill(['last_autosaved_at' => now()])->save();

        $this->invitation = $this->invitation->refresh()->loadMissing('template.category', 'events', 'loveStories');
        $this->events = $eventService->editorStateFor($this->invitation);
        $this->eventsDirty = false;
        $this->hasUnsavedChanges = false;
        $this->previewRevision++;
        $this->lastSavedAtLabel = $this->invitation->last_autosaved_at?->format('H:i:s') ?? now()->format('H:i:s');
        $this->saveNotice = "Jadwal acara berhasil disimpan pukul {$this->lastSavedAtLabel}";
    }

    public function autoSaveDraft(
        InvitationDraftService $draftService,
        InvitationEventService $eventService,
        InvitationStoryGiftService $storyGiftService,
    ): void {
        Gate::authorize('update', $this->invitation);

        if (! $this->hasUnsavedChanges) {
            return;
        }

        try {
            $this->persistChanges($draftService, $eventService, $storyGiftService, isAutoSave: true);
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());
            $this->saveError = 'Auto-save tertunda: periksa kembali field yang belum valid.';
        }
    }

    protected function persistChanges(
        InvitationDraftService $draftService,
        InvitationEventService $eventService,
        InvitationStoryGiftService $storyGiftService,
        bool $isAutoSave,
    ): void {
        $this->resetValidation();
        $this->saveError = null;

        $updated = $draftService->updateDraft($this->invitation, Auth::user(), [
            'groom_name' => $this->groom_name,
            'groom_nickname' => $this->groom_nickname,
            'groom_parents' => $this->groom_parents,
            'bride_name' => $this->bride_name,
            'bride_nickname' => $this->bride_nickname,
            'bride_parents' => $this->bride_parents,
            'couple_story_intro' => $this->couple_story_intro,
            'slug' => $this->slug,
            'music_enabled' => $this->music_enabled,
            'music_url' => $this->music_url,
        ], isAutoSave: $isAutoSave);

        if ($this->eventsDirty) {
            $eventService->syncEvents($updated, $this->events);
            $this->events = $eventService->editorStateFor($updated);
            $this->eventsDirty = false;
        }

        if ($this->storiesDirty) {
            $storyGiftService->syncLoveStories($updated, $this->loveStories);
            $this->loveStories = $storyGiftService->loveStoryEditorState($updated);
            $this->storiesDirty = false;
        }

        if ($this->giftDirty) {
            $storyGiftService->syncGiftInfo($updated, $this->giftAccounts);
            $this->giftAccounts = $storyGiftService->giftEditorState($updated);
            $this->giftDirty = false;
        }

        $this->invitation = $updated->loadMissing('template.category', 'events', 'loveStories');
        $this->slug = $this->invitation->slug;
        $this->hasUnsavedChanges = false;
        $this->previewRevision++;
        $this->lastSavedAtLabel = $this->invitation->last_autosaved_at?->format('H:i:s') ?? now()->format('H:i:s');
        $this->saveNotice = $isAutoSave
            ? "Draft tersimpan otomatis pukul {$this->lastSavedAtLabel}"
            : "Draft berhasil disimpan pukul {$this->lastSavedAtLabel}";
    }

    public function with(
        SubscriptionLimitService $limitService,
        ThemeConfigService $themeService,
        GalleryPhotoService $galleryService,
    ): array {
        $user = Auth::user();
        $quota = $limitService->getQuotaSummary($user);
        $template = $this->invitation->template;
        $resolvedTheme = $this->invitation->resolvedThemeConfig($themeService);

        return [
            'quota' => $quota,
            'template' => $template,
            'resolvedTheme' => $resolvedTheme,
            'cssDeclaration' => $themeService->cssVariablesDeclaration($resolvedTheme),
            'galleryPhotos' => $this->invitation->galleryPhotos()->ordered()->get(),
            'galleryQuota' => $galleryService->quotaSummary($user, $this->invitation),
        ];
    }
}; ?>

<div
    wire:poll.30s="autoSaveDraft"
    class="min-h-screen flex flex-col bg-muted text-foreground font-sans"
>
    <!-- Top Sticky Header (Diadaptasi dari templates/create-edit-invitation.html) -->
    <header class="h-[70px] bg-white border-b border-border flex items-center justify-between px-4 sm:px-6 shrink-0 sticky top-0 z-30 gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <a
                href="{{ route('invitations.index') }}"
                wire:navigate
                title="Kembali ke Undangan Saya"
                aria-label="Kembali ke Undangan Saya"
                class="size-10 flex items-center justify-center rounded-full hover:bg-muted transition-colors text-secondary hover:text-foreground shrink-0"
            >
                <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m12 19-7-7 7-7" />
                    <path d="M19 12H5" />
                </svg>
            </a>

            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <h1 class="font-bold text-base sm:text-lg leading-tight truncate text-foreground">
                        {{ $bride_nickname ?: $bride_name }} &amp; {{ $groom_nickname ?: $groom_name }}
                    </h1>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider {{ $invitation->status === 'published' ? 'bg-success/15 text-success' : 'bg-warning/25 text-foreground' }} shrink-0">
                        {{ $invitation->status === 'published' ? 'Terpublikasi' : 'Draft' }}
                    </span>
                </div>
                <p class="text-xs text-secondary truncate mt-0.5">
                    Template: <strong class="text-foreground">{{ $template?->name }}</strong>
                    &bull; <span class="font-mono">/{{ $slug }}</span>
                </p>
            </div>
        </div>

        <div class="flex items-center gap-3 shrink-0">
            <!-- Auto-save 30 detik status pill -->
            <div class="hidden md:inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-card-grey border border-border text-xs font-medium text-secondary">
                <span class="size-2 rounded-full {{ $saveError ? 'bg-error' : ($hasUnsavedChanges ? 'bg-warning animate-pulse' : 'bg-success') }}"></span>
                <span wire:loading.remove wire:target="autoSaveDraft,saveDraft">
                    @if ($saveError)
                        {{ $saveError }}
                    @elseif ($hasUnsavedChanges)
                        Perubahan belum disimpan (auto-save 30 dtk)
                    @elseif ($saveNotice)
                        {{ $saveNotice }}
                    @elseif ($lastSavedAtLabel)
                        Tersimpan otomatis pukul {{ $lastSavedAtLabel }}
                    @else
                        Auto-save aktif setiap 30 detik
                    @endif
                </span>
                <span wire:loading wire:target="autoSaveDraft,saveDraft">
                    Menyimpan draft...
                </span>
            </div>

            @if ($invitation->status === \App\Models\Invitation::STATUS_PUBLISHED)
                <a
                    href="{{ route('invitations.public', ['slug' => $slug]) }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="hidden sm:inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full bg-success/15 text-success hover:bg-success hover:text-white text-xs font-bold transition-colors"
                >
                    <span>Lihat Publik</span>
                </a>
            @endif

            <button
                type="button"
                wire:click="togglePublication"
                class="px-4 py-2 rounded-full text-xs font-bold cursor-pointer transition-colors {{ $invitation->status === \App\Models\Invitation::STATUS_PUBLISHED ? 'ring-1 ring-border bg-white hover:bg-muted text-foreground' : 'bg-success hover:opacity-90 text-white' }}"
            >
                {{ $invitation->status === \App\Models\Invitation::STATUS_PUBLISHED ? 'Unpublish' : 'Publish' }}
            </button>

            <button
                type="button"
                wire:click="saveDraft"
                wire:loading.attr="disabled"
                class="px-5 py-2.5 rounded-full bg-primary hover:bg-primary-hover text-white font-bold text-xs sm:text-sm cursor-pointer transition-colors shadow-sm shadow-primary/30 inline-flex items-center gap-2 disabled:opacity-60"
            >
                <svg class="size-4 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M15.2 3a2 2 0 0 1 1.4.6l3.8 3.8a2 2 0 0 1 .6 1.4V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z" />
                    <path d="M17 21v-7a1 1 0 0 0-1-1H8a1 1 0 0 0-1 1v7" />
                    <path d="M7 3v4a1 1 0 0 0 1 1h7" />
                </svg>
                <span wire:loading.remove wire:target="saveDraft">Simpan Draft</span>
                <span wire:loading wire:target="saveDraft">Menyimpan...</span>
            </button>
        </div>
    </header>

    <!-- Main Split Editor + Server-Rendered Live Preview -->
    <div class="flex-1 flex flex-col lg:flex-row lg:h-[calc(100vh-70px)] overflow-hidden">
        <!-- Left Form Panel -->
        <form wire:submit="saveDraft" class="w-full lg:w-[54%] bg-card-grey lg:border-r border-border overflow-y-auto p-5 sm:p-8 space-y-6">
            @if ($saveNotice)
                <div class="rounded-2xl bg-success/10 border border-success/30 px-4 py-3 text-xs sm:text-sm font-medium text-foreground flex items-center justify-between gap-3">
                    <span>{{ $saveNotice }}</span>
                    <button type="button" wire:click="$set('saveNotice', null)" class="text-xs font-bold text-secondary hover:text-foreground cursor-pointer">Tutup</button>
                </div>
            @endif

            @if ($saveError)
                <div class="rounded-2xl bg-error/10 border border-error/30 px-4 py-3 text-xs sm:text-sm font-medium text-error">
                    {{ $saveError }}
                </div>
            @endif

            @include('invitations.partials.locked-theme-card', [
                'template' => $template,
                'resolvedTheme' => $resolvedTheme,
            ])

            <!-- Tab Navigasi Editor (Data Pasangan | Acara & Lokasi | Kisah Cinta | Hadiah Digital | Galeri Foto) -->
            <div class="inline-flex flex-wrap items-center gap-1.5 p-1.5 rounded-2xl bg-white border border-border shadow-sm" role="tablist" aria-label="Bagian editor undangan">
                <button
                    type="button"
                    role="tab"
                    aria-selected="{{ $activeSection === 'couple' ? 'true' : 'false' }}"
                    wire:click="setSection('couple')"
                    class="px-3.5 py-2 rounded-xl text-xs sm:text-sm font-bold transition-all cursor-pointer {{ $activeSection === 'couple' ? 'bg-primary text-white shadow-sm shadow-primary/25' : 'text-secondary hover:text-foreground hover:bg-muted/60' }}"
                >
                    1. Data Pasangan
                </button>
                <button
                    type="button"
                    role="tab"
                    aria-selected="{{ $activeSection === 'events' ? 'true' : 'false' }}"
                    wire:click="setSection('events')"
                    class="px-3.5 py-2 rounded-xl text-xs sm:text-sm font-bold transition-all cursor-pointer {{ $activeSection === 'events' ? 'bg-primary text-white shadow-sm shadow-primary/25' : 'text-secondary hover:text-foreground hover:bg-muted/60' }}"
                >
                    2. Acara &amp; Lokasi
                </button>
                <button
                    type="button"
                    role="tab"
                    aria-selected="{{ $activeSection === 'stories' ? 'true' : 'false' }}"
                    wire:click="setSection('stories')"
                    class="px-3.5 py-2 rounded-xl text-xs sm:text-sm font-bold transition-all cursor-pointer {{ $activeSection === 'stories' ? 'bg-primary text-white shadow-sm shadow-primary/25' : 'text-secondary hover:text-foreground hover:bg-muted/60' }}"
                >
                    3. Kisah Cinta
                </button>
                <button
                    type="button"
                    role="tab"
                    aria-selected="{{ $activeSection === 'gift' ? 'true' : 'false' }}"
                    wire:click="setSection('gift')"
                    class="px-3.5 py-2 rounded-xl text-xs sm:text-sm font-bold transition-all cursor-pointer {{ $activeSection === 'gift' ? 'bg-primary text-white shadow-sm shadow-primary/25' : 'text-secondary hover:text-foreground hover:bg-muted/60' }}"
                >
                    4. Hadiah Digital
                </button>
                <button
                    type="button"
                    role="tab"
                    aria-selected="{{ $activeSection === 'gallery' ? 'true' : 'false' }}"
                    wire:click="setSection('gallery')"
                    class="px-3.5 py-2 rounded-xl text-xs sm:text-sm font-bold transition-all cursor-pointer {{ $activeSection === 'gallery' ? 'bg-primary text-white shadow-sm shadow-primary/25' : 'text-secondary hover:text-foreground hover:bg-muted/60' }}"
                >
                    5. Galeri Foto
                </button>
            </div>

            @if ($activeSection === 'events')
                @include('invitations.partials.events-fields-form', [
                    'events' => $events,
                ])
            @elseif ($activeSection === 'stories')
                @include('invitations.partials.love-stories-fields-form', [
                    'loveStories' => $loveStories,
                ])
            @elseif ($activeSection === 'gift')
                @include('invitations.partials.gift-info-fields-form', [
                    'giftAccounts' => $giftAccounts,
                ])
            @elseif ($activeSection === 'gallery')
                @include('invitations.partials.gallery-photos-form', [
                    'galleryPhotos' => $galleryPhotos,
                    'galleryQuota' => $galleryQuota,
                ])
            @else
                @include('invitations.partials.couple-fields-form', [
                    'canUseCustomSlug' => (bool) ($quota['custom_slug'] ?? false),
                    'tierName' => $quota['tier']->name ?? 'Free',
                    'slug' => $slug,
                    'showMusicSettings' => true,
                    'music_enabled' => $music_enabled,
                    'music_url' => $music_url,
                ])
            @endif
        </form>

        <!-- Right Live Preview Column (Server-side Rendered Blade + Locked CSS Variables) -->
        <section class="w-full lg:w-[46%] flex flex-col bg-card-grey overflow-hidden border-t lg:border-t-0 border-border">
            <div class="h-14 border-b border-border bg-white/90 px-5 sm:px-6 flex items-center justify-between shrink-0 gap-3">
                <div class="flex items-center gap-2 text-xs sm:text-sm font-bold text-foreground">
                    <span class="size-2 rounded-full bg-success"></span>
                    <span>Live Preview ({{ match ($previewViewport) { 'desktop' => '1440px', 'tablet' => '768px', default => '375px' } }})</span>
                </div>

                <div class="flex items-center gap-2">
                    <div class="inline-flex items-center gap-1 p-1 rounded-full bg-muted border border-border" role="group" aria-label="Pilih mode viewport preview">
                        <button
                            type="button"
                            wire:click="$set('previewViewport', 'desktop')"
                            class="px-2.5 py-1 rounded-full text-xs font-semibold transition-all cursor-pointer {{ $previewViewport === 'desktop' ? 'bg-white text-foreground shadow-sm' : 'text-secondary hover:text-foreground' }}"
                        >
                            1440px
                        </button>
                        <button
                            type="button"
                            wire:click="$set('previewViewport', 'tablet')"
                            class="px-2.5 py-1 rounded-full text-xs font-semibold transition-all cursor-pointer {{ $previewViewport === 'tablet' ? 'bg-white text-foreground shadow-sm' : 'text-secondary hover:text-foreground' }}"
                        >
                            768px
                        </button>
                        <button
                            type="button"
                            wire:click="$set('previewViewport', 'mobile')"
                            class="px-2.5 py-1 rounded-full text-xs font-semibold transition-all cursor-pointer {{ $previewViewport === 'mobile' ? 'bg-white text-foreground shadow-sm' : 'text-secondary hover:text-foreground' }}"
                        >
                            375px
                        </button>
                    </div>

                    <a
                        href="{{ route('invitations.render', $invitation) }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="text-xs font-semibold text-primary hover:underline hidden sm:inline"
                    >
                        Tab Baru
                    </a>
                </div>
            </div>

            <div class="flex-1 overflow-auto p-5 sm:p-8 flex justify-center items-start bg-[radial-gradient(#cbd5e1_1px,transparent_1px)] [background-size:18px_18px]">
                @if ($previewViewport === 'desktop')
                    <div
                        data-preview-viewport="desktop"
                        class="w-[1440px] shrink-0 bg-white rounded-2xl shadow-2xl border border-border overflow-hidden"
                        style="{{ $cssDeclaration }}"
                    >
                        <div class="h-8 bg-muted border-b border-border px-4 flex items-center justify-between text-[11px] font-mono text-secondary">
                            <span>/{{ $slug }} &bull; Desktop 1440px</span>
                            <span>Rev #{{ $previewRevision }}</span>
                        </div>
                        <iframe
                            src="{{ route('invitations.render', ['invitation' => $invitation, 'v' => $previewRevision]) }}"
                            title="Live Preview Desktop {{ $bride_name }} &amp; {{ $groom_name }}"
                            class="w-[1440px] h-[740px] bg-white border-0 block"
                        ></iframe>
                    </div>
                @elseif ($previewViewport === 'tablet')
                    <div
                        data-preview-viewport="tablet"
                        class="w-[768px] shrink-0 bg-white rounded-[1.75rem] shadow-2xl border-[5px] border-foreground/85 overflow-hidden"
                        style="{{ $cssDeclaration }}"
                    >
                        <div class="h-7 bg-muted border-b border-border px-4 flex items-center justify-between text-[11px] font-mono text-secondary">
                            <span>/{{ $slug }} &bull; Tablet 768px</span>
                            <span>Rev #{{ $previewRevision }}</span>
                        </div>
                        <iframe
                            src="{{ route('invitations.render', ['invitation' => $invitation, 'v' => $previewRevision]) }}"
                            title="Live Preview Tablet {{ $bride_name }} &amp; {{ $groom_name }}"
                            class="w-[768px] max-w-full h-[700px] bg-white border-0 block"
                        ></iframe>
                    </div>
                @else
                    <div
                        data-preview-viewport="mobile"
                        class="w-[375px] shrink-0 bg-white rounded-[2.25rem] shadow-2xl border-[6px] border-foreground/90 overflow-hidden"
                        style="{{ $cssDeclaration }}"
                    >
                        <div class="h-6 bg-foreground/90 flex items-center justify-center">
                            <span class="w-16 h-1.5 rounded-full bg-white/25"></span>
                        </div>
                        <iframe
                            src="{{ route('invitations.render', ['invitation' => $invitation, 'v' => $previewRevision]) }}"
                            title="Live Preview Mobile {{ $bride_name }} &amp; {{ $groom_name }}"
                            class="w-[375px] max-w-full h-[660px] bg-white border-0 block"
                        ></iframe>
                    </div>
                @endif
            </div>
        </section>
    </div>
</div>
