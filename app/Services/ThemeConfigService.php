<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ThemeConfigService
{
    public const HEX_COLOR_REGEX = '/^#[0-9A-Fa-f]{6}$/';

    public const FONT_HEADINGS = [
        'Playfair Display',
        'Cormorant Garamond',
        'Lora',
        'Merriweather',
        'Lexend Deca',
    ];

    public const FONT_BODIES = [
        'Lexend Deca',
        'Plus Jakarta Sans',
        'Lato',
        'Inter',
    ];

    public const BUTTON_STYLES = [
        'rounded' => 'Rounded (12px)',
        'pill' => 'Pill (Full)',
        'square' => 'Kotak Tegas',
    ];

    public const BACKGROUND_PATTERNS = [
        'none' => 'Polos Minimalis',
        'floral-01' => 'Motif Floral Halus',
        'batik-01' => 'Ornamen Nusantara',
        'minimal-dots' => 'Titik Geometris',
        'botanical-01' => 'Daun Botanical',
    ];

    public const SECTION_DIVIDERS = [
        'none' => 'Garis Lurus',
        'wave' => 'Gelombang Halus',
        'curve' => 'Kurva Elegan',
        'arch' => 'Bingkai Lengkung',
    ];

    public const LAYOUTS = [
        'invitation-templates.classic-floral' => [
            'label' => 'Klasik Floral Ivory',
            'description' => 'Layout elegan klasik dengan bingkai simetris dan kartu akad-resepsi.',
        ],
        'invitation-templates.modern-minimalist' => [
            'label' => 'Modern Minimalis Nordic',
            'description' => 'Layout editorial bersih berfokus pada tipografi tegas dan kartu jadwal.',
        ],
        'invitation-templates.adat-nusantara' => [
            'label' => 'Adat Nusantara Tradisional',
            'description' => 'Layout bernuansa budaya Indonesia dengan bingkai aksen hangat dan salam adat.',
        ],
        'invitation-templates.rustic-garden' => [
            'label' => 'Rustic Botanical Outdoor',
            'description' => 'Layout natural bernuansa taman outdoor yang hangat dan lapang.',
        ],
    ];

    /**
     * Return the default locked themeConfig payload.
     *
     * @return array<string, string>
     */
    public function defaultConfig(): array
    {
        return [
            'primaryColor' => '#8B5E3C',
            'secondaryColor' => '#F5E6D3',
            'accentColor' => '#D4A574',
            'fontHeading' => 'Playfair Display',
            'fontBody' => 'Lexend Deca',
            'backgroundPattern' => 'floral-01',
            'buttonStyle' => 'rounded',
            'buttonColor' => '#8B5E3C',
            'buttonTextColor' => '#FFFFFF',
            'sectionDivider' => 'wave',
        ];
    }

    /**
     * Validate a raw JSON string from the admin JSON editor and return normalized themeConfig.
     *
     * @return array<string, string>
     *
     * @throws ValidationException
     */
    public function parseJsonAndValidate(string $json): array
    {
        $decoded = json_decode($json, true);

        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            throw ValidationException::withMessages([
                'themeConfigJson' => ['Format JSON theme_config tidak valid. Pastikan struktur JSON menggunakan tanda kutip ganda dan sintaks yang benar.'],
            ]);
        }

        return $this->validateArray($decoded, 'themeConfigJson', flattenToField: true);
    }

    /**
     * Validate and normalize themeConfig array values to guarantee safe public rendering.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     *
     * @throws ValidationException
     */
    public function validateArray(array $input, string $errorField = 'themeConfig', bool $flattenToField = false): array
    {
        $colorRule = ['required', 'string', 'regex:'.self::HEX_COLOR_REGEX];

        $validator = Validator::make($input, [
            'primaryColor' => $colorRule,
            'secondaryColor' => $colorRule,
            'accentColor' => $colorRule,
            'buttonColor' => $colorRule,
            'buttonTextColor' => $colorRule,
            'fontHeading' => ['required', 'string', Rule::in(self::FONT_HEADINGS)],
            'fontBody' => ['required', 'string', Rule::in(self::FONT_BODIES)],
            'buttonStyle' => ['required', 'string', Rule::in(array_keys(self::BUTTON_STYLES))],
            'backgroundPattern' => ['required', 'string', Rule::in(array_keys(self::BACKGROUND_PATTERNS))],
            'sectionDivider' => ['required', 'string', Rule::in(array_keys(self::SECTION_DIVIDERS))],
        ], [
            '*.required' => 'Field :attribute wajib diisi pada konfigurasi themeConfig.',
            'primaryColor.regex' => 'Primary Color harus berupa kode warna hex 6 digit valid (contoh: #8B5E3C).',
            'secondaryColor.regex' => 'Secondary Color harus berupa kode warna hex 6 digit valid (contoh: #F5E6D3).',
            'accentColor.regex' => 'Accent Color harus berupa kode warna hex 6 digit valid (contoh: #D4A574).',
            'buttonColor.regex' => 'Button Color harus berupa kode warna hex 6 digit valid (contoh: #8B5E3C).',
            'buttonTextColor.regex' => 'Button Text Color harus berupa kode warna hex 6 digit valid (contoh: #FFFFFF).',
            'fontHeading.in' => 'Font Heading tidak termasuk daftar font yang diizinkan.',
            'fontBody.in' => 'Font Body tidak termasuk daftar font yang diizinkan.',
            'buttonStyle.in' => 'Button Style harus salah satu dari: rounded, pill, atau square.',
            'backgroundPattern.in' => 'Background Pattern tidak valid.',
            'sectionDivider.in' => 'Section Divider tidak valid.',
        ]);

        if ($validator->fails()) {
            if ($flattenToField) {
                throw ValidationException::withMessages([
                    $errorField => $validator->errors()->all(),
                ]);
            }

            $prefixedErrors = [];
            foreach ($validator->errors()->messages() as $key => $messages) {
                $prefixedErrors[$errorField.'.'.$key] = $messages;
            }

            throw ValidationException::withMessages($prefixedErrors);
        }

        $validated = $validator->validated();

        return [
            'primaryColor' => strtoupper($validated['primaryColor']),
            'secondaryColor' => strtoupper($validated['secondaryColor']),
            'accentColor' => strtoupper($validated['accentColor']),
            'fontHeading' => $validated['fontHeading'],
            'fontBody' => $validated['fontBody'],
            'backgroundPattern' => $validated['backgroundPattern'],
            'buttonStyle' => $validated['buttonStyle'],
            'buttonColor' => strtoupper($validated['buttonColor']),
            'buttonTextColor' => strtoupper($validated['buttonTextColor']),
            'sectionDivider' => $validated['sectionDivider'],
        ];
    }

    /**
     * Merge saved config with defaults so partial legacy payloads never crash preview rendering.
     *
     * @param  array<string, mixed>|null  $config
     * @return array<string, string>
     */
    public function resolveForRender(?array $config): array
    {
        $merged = array_merge($this->defaultConfig(), $config ?? []);

        return [
            'primaryColor' => preg_match(self::HEX_COLOR_REGEX, (string) $merged['primaryColor']) ? strtoupper((string) $merged['primaryColor']) : '#8B5E3C',
            'secondaryColor' => preg_match(self::HEX_COLOR_REGEX, (string) $merged['secondaryColor']) ? strtoupper((string) $merged['secondaryColor']) : '#F5E6D3',
            'accentColor' => preg_match(self::HEX_COLOR_REGEX, (string) $merged['accentColor']) ? strtoupper((string) $merged['accentColor']) : '#D4A574',
            'buttonColor' => preg_match(self::HEX_COLOR_REGEX, (string) $merged['buttonColor']) ? strtoupper((string) $merged['buttonColor']) : '#8B5E3C',
            'buttonTextColor' => preg_match(self::HEX_COLOR_REGEX, (string) $merged['buttonTextColor']) ? strtoupper((string) $merged['buttonTextColor']) : '#FFFFFF',
            'fontHeading' => in_array($merged['fontHeading'], self::FONT_HEADINGS, true) ? (string) $merged['fontHeading'] : 'Playfair Display',
            'fontBody' => in_array($merged['fontBody'], self::FONT_BODIES, true) ? (string) $merged['fontBody'] : 'Lexend Deca',
            'buttonStyle' => array_key_exists((string) $merged['buttonStyle'], self::BUTTON_STYLES) ? (string) $merged['buttonStyle'] : 'rounded',
            'backgroundPattern' => array_key_exists((string) $merged['backgroundPattern'], self::BACKGROUND_PATTERNS) ? (string) $merged['backgroundPattern'] : 'floral-01',
            'sectionDivider' => array_key_exists((string) $merged['sectionDivider'], self::SECTION_DIVIDERS) ? (string) $merged['sectionDivider'] : 'wave',
        ];
    }

    /**
     * Return registered Blade invitation layouts.
     *
     * @return array<string, array{label: string, description: string}>
     */
    public function availableLayouts(): array
    {
        return self::LAYOUTS;
    }

    /**
     * Check whether the Blade path is on the safe registered allowlist and exists on disk.
     */
    public function isValidBladePath(string $bladePath): bool
    {
        return array_key_exists($bladePath, self::LAYOUTS) && View::exists($bladePath);
    }

    /**
     * Map buttonStyle token to CSS border-radius value.
     */
    public function buttonBorderRadius(array $config): string
    {
        return match ($config['buttonStyle'] ?? 'rounded') {
            'pill' => '9999px',
            'square' => '6px',
            default => '12px',
        };
    }

    /**
     * Build safe inline CSS background-image snippet matching backgroundPattern.
     */
    public function patternCss(array $config): string
    {
        $accent = $config['accentColor'] ?? '#D4A574';

        return match ($config['backgroundPattern'] ?? 'none') {
            'minimal-dots' => "background-image: radial-gradient({$accent}26 1.25px, transparent 1.25px); background-size: 20px 20px;",
            'floral-01' => "background-image: radial-gradient(circle at 20% 20%, {$accent}22 0, transparent 45%), radial-gradient(circle at 80% 70%, {$accent}22 0, transparent 45%);",
            'batik-01' => "background-image: linear-gradient(45deg, {$accent}14 25%, transparent 25%), linear-gradient(-45deg, {$accent}14 25%, transparent 25%); background-size: 28px 28px;",
            'botanical-01' => "background-image: radial-gradient(ellipse at top right, {$accent}26, transparent 55%), radial-gradient(ellipse at bottom left, {$accent}1C, transparent 55%);",
            default => '',
        };
    }

    /**
     * Construct Google Fonts CSS stylesheet URL for heading and body fonts.
     */
    public function googleFontsUrl(array $config): string
    {
        $families = collect([
            $config['fontHeading'] ?? 'Playfair Display',
            $config['fontBody'] ?? 'Lexend Deca',
        ])->unique()->map(fn (string $font) => 'family='.str_replace(' ', '+', $font).':ital,wght@0,400;0,600;0,700;1,400');

        return 'https://fonts.googleapis.com/css2?'.$families->implode('&').'&display=swap';
    }

    /**
     * Provide realistic sample Indonesian wedding data for admin and catalog previews.
     *
     * @return array<string, mixed>
     */
    public function dummyInvitationData(): array
    {
        return [
            'guest_name' => 'Bapak/Ibu Tamu Kehormatan',
            'groom_name' => 'Raka Pratama',
            'bride_name' => 'Dina Lestari',
            'groom_parents' => 'Putra dari Bpk. Hendra Wijaya & Ibu Siti Aminah',
            'bride_parents' => 'Putri dari Bpk. Agus Santoso & Ibu Dewi Kurnia',
            'quote' => 'Dan di antara tanda-tanda kebesaran-Nya ialah Dia menciptakan pasangan-pasangan untukmu agar kamu cenderung dan merasa tenteram kepadanya.',
            'events' => [
                [
                    'title' => 'Akad Nikah',
                    'date' => 'Minggu, 18 Oktober 2026',
                    'time' => '08:00 - 10:00 WIB',
                    'venue' => 'Masjid Agung Al-Azhar',
                    'address' => 'Jl. Sisingamangaraja No. 1, Kebayoran Baru, Jakarta Selatan',
                ],
                [
                    'title' => 'Resepsi Pernikahan',
                    'date' => 'Minggu, 18 Oktober 2026',
                    'time' => '11:00 - 14:00 WIB',
                    'venue' => 'Balai Kartini Grand Ballroom',
                    'address' => 'Jl. Gatot Subroto Kav. 37, Kuningan, Jakarta Selatan',
                ],
            ],
            'love_story' => [
                ['year' => '2022', 'title' => 'Pertama Bertemu', 'story' => 'Dipertemukan dalam proyek kolaborasi kampus di Yogyakarta.'],
                ['year' => '2025', 'title' => 'Lamaran Keluarga', 'story' => 'Mengikat janji suci di hadapan kedua keluarga besar.'],
            ],
            'gift_info' => [
                ['provider' => 'Bank BCA', 'account_number' => '1234567890', 'account_name' => 'Dina Lestari'],
                ['provider' => 'GoPay / OVO', 'account_number' => '0812-3456-7890', 'account_name' => 'Raka Pratama'],
            ],
            'wishes' => [
                ['name' => 'Nadia Putri', 'attendance' => 'Hadir', 'message' => 'Selamat menempuh hidup baru Dina & Raka! Semoga sakinah mawaddah warahmah.'],
                ['name' => 'Bima Sakti', 'attendance' => 'Hadir', 'message' => 'Lancar sampai hari H, doa terbaik untuk keluarga kecil kalian nanti.'],
            ],
        ];
    }
}
