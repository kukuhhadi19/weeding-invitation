<?php

namespace App\Services;

use App\Models\Invitation;
use App\Models\Template;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InvitationDraftService
{
    /**
     * Reserved system slugs blocked from public /{slug} collisions (AGENTS.md invariant #4).
     *
     * @var array<int, string>
     */
    public const RESERVED_SLUGS = [
        'admin',
        'api',
        'login',
        'register',
        'logout',
        'dashboard',
        'templates',
        'subscription',
        'transactions',
        'invitations',
        'profile',
        'verify-email',
        'forgot-password',
        'reset-password',
        'confirm-password',
        'email',
        'up',
        'storage',
        'livewire',
        'build',
        'assets',
        'favicon.ico',
        'robots.txt',
    ];

    /**
     * Built-in safe local audio presets usable offline and without external CDN dependencies.
     *
     * @var array<string, string>
     */
    public const MUSIC_PRESETS = [
        'audio/romantic-piano.wav' => 'Piano Romantis (Instrumen Lembut)',
    ];

    public function __construct(
        protected SubscriptionLimitService $limitService,
        protected TemplateCatalogService $catalogService,
    ) {}

    /**
     * Create a new draft invitation after verifying template access and subscription quota.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function createDraft(User $user, Template $template, array $input): Invitation
    {
        if (! $this->catalogService->isVisibleToUser($template, $user)) {
            throw new AuthorizationException('Template tidak ditemukan atau sedang nonaktif.');
        }

        if (! $this->limitService->canUseTemplate($user, (bool) $template->is_premium)) {
            throw new AuthorizationException('Template Premium memerlukan upgrade paket langganan terlebih dahulu.');
        }

        $validated = $this->validateCoupleInput($input, $user);

        return DB::transaction(function () use ($user, $template, $validated): Invitation {
            // Re-check quota inside transaction to guard against concurrent draft creation.
            if ($this->limitService->hasReachedInvitationLimit($user)) {
                throw new AuthorizationException('Kuota undangan aktif Anda sudah penuh. Silakan upgrade paket terlebih dahulu.');
            }

            $slug = $this->resolveSlugForCreate(
                $user,
                $validated['slug'] ?? null,
                $validated['groom_nickname'] ?: $validated['groom_name'],
                $validated['bride_nickname'] ?: $validated['bride_name'],
            );

            return Invitation::create([
                'user_id' => $user->id,
                'template_id' => $template->id,
                'slug' => $slug,
                'status' => Invitation::STATUS_DRAFT,
                'groom_name' => $validated['groom_name'],
                'groom_nickname' => $validated['groom_nickname'] ?: null,
                'groom_parents' => $validated['groom_parents'] ?: null,
                'bride_name' => $validated['bride_name'],
                'bride_nickname' => $validated['bride_nickname'] ?: null,
                'bride_parents' => $validated['bride_parents'] ?: null,
                'couple_story_intro' => $validated['couple_story_intro'] ?: null,
                'last_autosaved_at' => now(),
            ]);
        });
    }

    /**
     * Persist draft couple details without ever altering template_id or themeConfig.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function updateDraft(Invitation $invitation, User $user, array $input, bool $isAutoSave = false): Invitation
    {
        $validated = $this->validateCoupleInput($input, $user, $invitation);

        $attributes = [
            'groom_name' => $validated['groom_name'],
            'groom_nickname' => $validated['groom_nickname'] ?: null,
            'groom_parents' => $validated['groom_parents'] ?: null,
            'bride_name' => $validated['bride_name'],
            'bride_nickname' => $validated['bride_nickname'] ?: null,
            'bride_parents' => $validated['bride_parents'] ?: null,
            'couple_story_intro' => $validated['couple_story_intro'] ?: null,
            'last_autosaved_at' => now(),
        ];

        if (array_key_exists('music_enabled', $input)) {
            $musicEnabled = filter_var($input['music_enabled'], FILTER_VALIDATE_BOOLEAN);
            $attributes['music_enabled'] = $musicEnabled;
            $attributes['music_url'] = $musicEnabled
                ? ($validated['music_url'] ?: 'audio/romantic-piano.wav')
                : ($validated['music_url'] ?: null);
        }

        // Custom slugs are restricted to tiers with custom_slug permission.
        if ($this->limitService->canUseCustomSlug($user) && filled($validated['slug'] ?? null)) {
            $attributes['slug'] = $validated['slug'];
        }

        $invitation->fill($attributes);
        $invitation->save();

        return $invitation->refresh();
    }

    /**
     * Generate a unique URL-safe slug from couple names with a random fallback suffix.
     */
    public function generateUniqueSlug(string $groom, string $bride, ?int $ignoreId = null): string
    {
        $base = Str::slug(trim($groom).' '.trim($bride));
        if ($base === '' || in_array($base, self::RESERVED_SLUGS, true)) {
            $base = 'undangan-kami';
        }

        $base = Str::limit($base, 64, '');

        do {
            $candidate = $base.'-'.strtolower(Str::random(5));
        } while ($this->slugExists($candidate, $ignoreId) || in_array($candidate, self::RESERVED_SLUGS, true));

        return $candidate;
    }

    /**
     * Suggest an available alternative slug when a custom slug collides or is reserved.
     */
    public function suggestAlternativeSlug(string $desiredSlug, ?int $ignoreId = null): string
    {
        $base = Str::slug($desiredSlug);
        if ($base === '' || in_array($base, self::RESERVED_SLUGS, true)) {
            $base = 'undangan-kami';
        }

        $base = Str::limit($base, 68, '');
        $suffix = 2;

        while ($this->slugExists("{$base}-{$suffix}", $ignoreId) || in_array("{$base}-{$suffix}", self::RESERVED_SLUGS, true)) {
            $suffix++;
        }

        return "{$base}-{$suffix}";
    }

    /**
     * Return regex pattern excluding all system reserved slugs for public route matching.
     */
    public static function reservedSlugExclusionRegex(): string
    {
        $escaped = array_map(
            static fn (string $slug): string => preg_quote($slug, '/'),
            self::RESERVED_SLUGS,
        );

        return '^(?!('.implode('|', $escaped).')$)[a-z0-9]+(?:-[a-z0-9]+)*$';
    }

    /**
     * Validate and normalize couple, slug, and optional music fields in Bahasa Indonesia.
     * Theme attributes are intentionally excluded so end-users cannot override template colors or fonts.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validateCoupleInput(array $input, User $user, ?Invitation $invitation = null): array
    {
        $canCustomSlug = $this->limitService->canUseCustomSlug($user);
        $rawMusicUrl = trim((string) ($input['music_url'] ?? ''));

        $normalized = [
            'groom_name' => trim((string) ($input['groom_name'] ?? '')),
            'groom_nickname' => trim((string) ($input['groom_nickname'] ?? '')),
            'groom_parents' => trim((string) ($input['groom_parents'] ?? '')),
            'bride_name' => trim((string) ($input['bride_name'] ?? '')),
            'bride_nickname' => trim((string) ($input['bride_nickname'] ?? '')),
            'bride_parents' => trim((string) ($input['bride_parents'] ?? '')),
            'couple_story_intro' => trim((string) ($input['couple_story_intro'] ?? '')),
            'slug' => $canCustomSlug && filled($input['slug'] ?? null)
                ? Str::slug(trim((string) $input['slug']))
                : null,
            'music_url' => $rawMusicUrl !== '' ? $rawMusicUrl : null,
        ];

        $slugRules = ['nullable', 'string', 'min:3', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'];
        if ($canCustomSlug && $normalized['slug'] !== null) {
            $slugRules[] = Rule::notIn(self::RESERVED_SLUGS);
            $slugRules[] = Rule::unique('invitations', 'slug')->ignore($invitation?->id);
        }

        $suggestion = null;
        if ($normalized['slug'] !== null) {
            $suggestion = $this->suggestAlternativeSlug($normalized['slug'], $invitation?->id);
        }

        $validator = Validator::make($normalized, [
            'groom_name' => ['required', 'string', 'min:2', 'max:120'],
            'groom_nickname' => ['nullable', 'string', 'max:60'],
            'groom_parents' => ['nullable', 'string', 'max:255'],
            'bride_name' => ['required', 'string', 'min:2', 'max:120'],
            'bride_nickname' => ['nullable', 'string', 'max:60'],
            'bride_parents' => ['nullable', 'string', 'max:255'],
            'couple_story_intro' => ['nullable', 'string', 'max:1000'],
            'slug' => $slugRules,
            'music_url' => ['nullable', 'string', 'max:500'],
        ], [
            'groom_name.required' => 'Nama lengkap mempelai pria wajib diisi.',
            'groom_name.min' => 'Nama lengkap mempelai pria minimal 2 karakter.',
            'groom_name.max' => 'Nama lengkap mempelai pria maksimal 120 karakter.',
            'groom_nickname.max' => 'Nama panggilan mempelai pria maksimal 60 karakter.',
            'groom_parents.max' => 'Nama orang tua mempelai pria maksimal 255 karakter.',
            'bride_name.required' => 'Nama lengkap mempelai wanita wajib diisi.',
            'bride_name.min' => 'Nama lengkap mempelai wanita minimal 2 karakter.',
            'bride_name.max' => 'Nama lengkap mempelai wanita maksimal 120 karakter.',
            'bride_nickname.max' => 'Nama panggilan mempelai wanita maksimal 60 karakter.',
            'bride_parents.max' => 'Nama orang tua mempelai wanita maksimal 255 karakter.',
            'couple_story_intro.max' => 'Kutipan / pengantar maksimal 1000 karakter.',
            'slug.min' => 'Slug undangan minimal 3 karakter.',
            'slug.max' => 'Slug undangan maksimal 80 karakter.',
            'slug.regex' => 'Slug undangan hanya boleh berisi huruf kecil, angka, dan tanda hubung (-).',
            'slug.not_in' => 'Slug tersebut merupakan rute sistem yang dicadangkan dan tidak dapat digunakan.'.($suggestion ? " Alternatif tersedia: {$suggestion}" : ''),
            'slug.unique' => 'Slug undangan tersebut sudah dipakai.'.($suggestion ? " Alternatif tersedia: {$suggestion}" : ' Silakan pilih slug lain.'),
        ]);

        $validator->after(function ($validator) use ($normalized): void {
            $musicUrl = $normalized['music_url'];
            if ($musicUrl === null || array_key_exists($musicUrl, self::MUSIC_PRESETS)) {
                return;
            }

            if (! filter_var($musicUrl, FILTER_VALIDATE_URL)) {
                $validator->errors()->add('music_url', 'Tautan audio latar harus berupa URL HTTPS yang valid atau pilih preset bawaan.');

                return;
            }

            $scheme = strtolower((string) parse_url($musicUrl, PHP_URL_SCHEME));
            if ($scheme !== 'https') {
                $validator->errors()->add('music_url', 'Tautan audio eksternal wajib menggunakan protokol HTTPS.');
            }
        });

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $normalized;
    }

    private function resolveSlugForCreate(User $user, ?string $customSlug, string $groom, string $bride): string
    {
        if ($this->limitService->canUseCustomSlug($user) && filled($customSlug)) {
            return (string) $customSlug;
        }

        return $this->generateUniqueSlug($groom, $bride);
    }

    private function slugExists(string $slug, ?int $ignoreId = null): bool
    {
        $query = Invitation::query()->where('slug', $slug);
        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        return $query->exists();
    }
}
