<?php

namespace App\Services;

use App\Models\Invitation;
use App\Models\LoveStory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InvitationStoryGiftService
{
    public const MIN_LOVE_STORIES = 1;

    public const MAX_LOVE_STORIES = 10;

    public const MAX_GIFT_ACCOUNTS = 10;

    public const TYPE_BANK = 'bank';

    public const TYPE_EWALLET = 'ewallet';

    /**
     * Curated bank & e-wallet providers common for Indonesian digital envelopes.
     *
     * @var array<string, array<int, string>>
     */
    public const PROVIDERS = [
        self::TYPE_BANK => [
            'Bank BCA',
            'Bank BRI',
            'Bank Mandiri',
            'Bank BNI',
            'Bank BSI',
            'Bank CIMB Niaga',
            'Bank Permata',
            'Bank Danamon',
        ],
        self::TYPE_EWALLET => [
            'GoPay',
            'OVO',
            'DANA',
            'ShopeePay',
            'LinkAja',
        ],
    ];

    /**
     * Prepare initial Love Story timeline state for Livewire CRUD repeater.
     * Ensures at least 1 starter item slot is present in the editor.
     *
     * @return array<int, array{title: string, story_date: string, description: string, sort_order: int}>
     */
    public function loveStoryEditorState(Invitation $invitation): array
    {
        $stories = $invitation->loveStories()->ordered()->get();

        if ($stories->isEmpty()) {
            return [
                [
                    'title' => '',
                    'story_date' => '',
                    'description' => '',
                    'sort_order' => 0,
                ],
            ];
        }

        return $stories->values()->map(fn (LoveStory $story, int $index): array => [
            'title' => (string) $story->title,
            'story_date' => $story->story_date?->format('Y-m-d') ?? '',
            'description' => (string) $story->description,
            'sort_order' => $index,
        ])->all();
    }

    /**
     * Prepare initial Digital Gift accounts state from invitations.gift_info JSON column.
     *
     * @return array<int, array{type: string, provider: string, account_number: string, account_name: string}>
     */
    public function giftEditorState(Invitation $invitation): array
    {
        $raw = $invitation->gift_info;

        if ($raw === null) {
            return [
                [
                    'type' => self::TYPE_BANK,
                    'provider' => 'Bank BCA',
                    'account_number' => '',
                    'account_name' => '',
                ],
            ];
        }

        return $this->normalizeGiftAccountList($raw);
    }

    /**
     * Validate and synchronize Love Story timeline entries (min 1, max 10) atomically.
     *
     * @param  array<int, array<string, mixed>>  $entries
     * @return Collection<int, LoveStory>
     *
     * @throws ValidationException
     */
    public function syncLoveStories(Invitation $invitation, array $entries): Collection
    {
        $reindexed = array_values($entries);
        $count = count($reindexed);

        if ($count < self::MIN_LOVE_STORIES) {
            throw ValidationException::withMessages([
                'loveStories' => ['Timeline Kisah Cinta minimal harus memiliki 1 cerita.'],
            ]);
        }

        if ($count > self::MAX_LOVE_STORIES) {
            throw ValidationException::withMessages([
                'loveStories' => ['Timeline Kisah Cinta maksimal berisi '.self::MAX_LOVE_STORIES.' entri cerita.'],
            ]);
        }

        $normalized = [];
        foreach ($reindexed as $index => $entry) {
            $normalized[] = [
                'title' => trim((string) ($entry['title'] ?? '')),
                'story_date' => trim((string) ($entry['story_date'] ?? '')),
                'description' => trim((string) ($entry['description'] ?? '')),
                'sort_order' => $index,
            ];
        }

        $validator = Validator::make(['loveStories' => $normalized], [
            'loveStories' => ['required', 'array', 'min:'.self::MIN_LOVE_STORIES, 'max:'.self::MAX_LOVE_STORIES],
            'loveStories.*.title' => ['required', 'string', 'min:2', 'max:120'],
            'loveStories.*.story_date' => ['required', 'date'],
            'loveStories.*.description' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'loveStories.min' => 'Timeline Kisah Cinta minimal harus memiliki 1 cerita.',
            'loveStories.max' => 'Timeline Kisah Cinta maksimal berisi '.self::MAX_LOVE_STORIES.' entri cerita.',
            'loveStories.*.title.required' => 'Judul momen kisah cinta wajib diisi.',
            'loveStories.*.title.min' => 'Judul momen kisah cinta minimal 2 karakter.',
            'loveStories.*.title.max' => 'Judul momen kisah cinta maksimal 120 karakter.',
            'loveStories.*.story_date.required' => 'Tanggal momen kisah cinta wajib diisi.',
            'loveStories.*.story_date.date' => 'Format tanggal momen kisah cinta tidak valid.',
            'loveStories.*.description.required' => 'Deskripsi cerita cinta wajib diisi.',
            'loveStories.*.description.min' => 'Deskripsi cerita cinta minimal 5 karakter.',
            'loveStories.*.description.max' => 'Deskripsi cerita cinta maksimal 1000 karakter.',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return DB::transaction(function () use ($invitation, $normalized): Collection {
            $invitation->loveStories()->delete();

            foreach ($normalized as $index => $row) {
                $invitation->loveStories()->create([
                    'title' => $row['title'],
                    'story_date' => $row['story_date'],
                    'description' => $row['description'],
                    'sort_order' => $index,
                ]);
            }

            $invitation->forceFill(['last_autosaved_at' => now()])->save();

            return $invitation->loveStories()->ordered()->get();
        });
    }

    /**
     * Validate and store bank & e-wallet digital gift entries in invitations.gift_info JSON column.
     *
     * @param  array<int, array<string, mixed>>  $accounts
     * @return array<int, array{type: string, provider: string, account_number: string, account_name: string}>
     *
     * @throws ValidationException
     */
    public function syncGiftInfo(Invitation $invitation, array $accounts): array
    {
        $reindexed = array_values($accounts);

        if (count($reindexed) > self::MAX_GIFT_ACCOUNTS) {
            throw ValidationException::withMessages([
                'giftAccounts' => ['Maksimal '.self::MAX_GIFT_ACCOUNTS.' rekening atau dompet digital yang dapat ditambahkan.'],
            ]);
        }

        $normalized = [];
        foreach ($reindexed as $account) {
            $type = trim((string) ($account['type'] ?? self::TYPE_BANK));
            $normalized[] = [
                'type' => in_array($type, [self::TYPE_BANK, self::TYPE_EWALLET], true) ? $type : self::TYPE_BANK,
                'provider' => trim((string) ($account['provider'] ?? '')),
                'account_number' => trim((string) ($account['account_number'] ?? '')),
                'account_name' => trim((string) ($account['account_name'] ?? '')),
            ];
        }

        $validator = Validator::make(['giftAccounts' => $normalized], [
            'giftAccounts' => ['array', 'max:'.self::MAX_GIFT_ACCOUNTS],
            'giftAccounts.*.type' => ['required', Rule::in([self::TYPE_BANK, self::TYPE_EWALLET])],
            'giftAccounts.*.provider' => ['required', 'string', 'min:2', 'max:60'],
            'giftAccounts.*.account_number' => ['required', 'string', 'min:4', 'max:40', 'regex:/^[0-9+\-\s]+$/'],
            'giftAccounts.*.account_name' => ['required', 'string', 'min:2', 'max:120'],
        ], [
            'giftAccounts.max' => 'Maksimal '.self::MAX_GIFT_ACCOUNTS.' rekening atau dompet digital yang dapat ditambahkan.',
            'giftAccounts.*.type.required' => 'Tipe rekening / e-wallet wajib dipilih.',
            'giftAccounts.*.type.in' => 'Tipe hadiah harus Transfer Bank atau E-Wallet.',
            'giftAccounts.*.provider.required' => 'Nama bank atau penyedia e-wallet wajib diisi.',
            'giftAccounts.*.provider.min' => 'Nama bank / e-wallet minimal 2 karakter.',
            'giftAccounts.*.account_number.required' => 'Nomor rekening atau nomor e-wallet wajib diisi.',
            'giftAccounts.*.account_number.min' => 'Nomor rekening atau nomor e-wallet minimal 4 digit.',
            'giftAccounts.*.account_number.regex' => 'Nomor rekening / e-wallet hanya boleh berisi angka, spasi, tanda (+), atau (-).',
            'giftAccounts.*.account_name.required' => 'Nama pemilik rekening / akun wajib diisi.',
            'giftAccounts.*.account_name.min' => 'Nama pemilik rekening minimal 2 karakter.',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $invitation->forceFill([
            'gift_info' => $normalized,
            'last_autosaved_at' => now(),
        ])->save();

        return $normalized;
    }

    /**
     * Prepare Love Story & Digital Gift arrays for invitation Blade template rendering.
     *
     * @param  array<string, mixed>  $fallbackDummyData
     * @return array{
     *     love_story: array<int, array{year: string, date_label: string, title: string, story: string}>,
     *     gift_info: array<int, array{type: string, provider: string, account_number: string, account_name: string}>,
     * }
     */
    public function buildRenderPayload(Invitation $invitation, array $fallbackDummyData): array
    {
        $persistedStories = $invitation->loveStories()->ordered()->get();

        $loveStoryPayload = $persistedStories->isNotEmpty()
            ? $persistedStories->map(fn (LoveStory $story): array => [
                'year' => $story->formattedYearOrMonth(),
                'date_label' => $story->formattedDate(),
                'title' => $story->title,
                'story' => $story->description,
            ])->all()
            : $fallbackDummyData['love_story'];

        $giftPayload = $invitation->gift_info !== null
            ? $this->normalizeGiftAccountList($invitation->gift_info)
            : $this->normalizeGiftAccountList($fallbackDummyData['gift_info'] ?? []);

        return [
            'love_story' => $loveStoryPayload,
            'gift_info' => $giftPayload,
        ];
    }

    /**
     * @return array<int, array{type: string, provider: string, account_number: string, account_name: string}>
     */
    public function normalizeGiftAccountList(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $normalized = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }

            $provider = trim((string) ($item['provider'] ?? ''));
            $accountNumber = trim((string) ($item['account_number'] ?? ''));
            $accountName = trim((string) ($item['account_name'] ?? ''));

            if ($provider === '' && $accountNumber === '' && $accountName === '') {
                continue;
            }

            $rawType = strtolower(trim((string) ($item['type'] ?? '')));
            $inferredType = $rawType !== '' && in_array($rawType, [self::TYPE_BANK, self::TYPE_EWALLET], true)
                ? $rawType
                : ($this->looksLikeEwallet($provider) ? self::TYPE_EWALLET : self::TYPE_BANK);

            $normalized[] = [
                'type' => $inferredType,
                'provider' => $provider,
                'account_number' => $accountNumber,
                'account_name' => $accountName,
            ];
        }

        return array_values($normalized);
    }

    private function looksLikeEwallet(string $provider): bool
    {
        $lower = strtolower($provider);
        foreach (self::PROVIDERS[self::TYPE_EWALLET] as $walletName) {
            if (str_contains($lower, strtolower($walletName))) {
                return true;
            }
        }

        return false;
    }
}
