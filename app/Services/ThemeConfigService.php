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
            'fontHeading' => in_array($merged['fontHeading'], self::FONT_HEADINGS, true) ? (string) $merged['fontHeading'] : 'Playfair Display',
            'fontBody' => in_array($merged['fontBody'], self::FONT_BODIES, true) ? (string) $merged['fontBody'] : 'Lexend Deca',
            'backgroundPattern' => array_key_exists((string) $merged['backgroundPattern'], self::BACKGROUND_PATTERNS) ? (string) $merged['backgroundPattern'] : 'floral-01',
            'buttonStyle' => array_key_exists((string) $merged['buttonStyle'], self::BUTTON_STYLES) ? (string) $merged['buttonStyle'] : 'rounded',
            'buttonColor' => preg_match(self::HEX_COLOR_REGEX, (string) $merged['buttonColor']) ? strtoupper((string) $merged['buttonColor']) : '#8B5E3C',
            'buttonTextColor' => preg_match(self::HEX_COLOR_REGEX, (string) $merged['buttonTextColor']) ? strtoupper((string) $merged['buttonTextColor']) : '#FFFFFF',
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
     * Build locked CSS custom properties from template theme_config.
     * Emits both semantic tokens (--color-primary, etc.) and template tokens (--inv-primary, etc.).
     *
     * @param  array<string, mixed>|null  $config
     * @return array<string, string>
     */
    public function cssCustomProperties(?array $config): array
    {
        $resolved = $this->resolveForRender($config);
        $buttonRadius = $this->buttonBorderRadius($resolved);
        $fontHeading = "'{$resolved['fontHeading']}', Georgia, serif";
        $fontBody = "'{$resolved['fontBody']}', sans-serif";

        return [
            '--color-primary' => $resolved['primaryColor'],
            '--color-secondary' => $resolved['secondaryColor'],
            '--color-accent' => $resolved['accentColor'],
            '--color-button' => $resolved['buttonColor'],
            '--color-button-text' => $resolved['buttonTextColor'],
            '--button-radius' => $buttonRadius,
            '--font-heading' => $fontHeading,
            '--font-body' => $fontBody,
            '--inv-primary' => $resolved['primaryColor'],
            '--inv-secondary' => $resolved['secondaryColor'],
            '--inv-accent' => $resolved['accentColor'],
            '--inv-btn-bg' => $resolved['buttonColor'],
            '--inv-btn-text' => $resolved['buttonTextColor'],
            '--inv-btn-radius' => $buttonRadius,
            '--inv-font-heading' => $fontHeading,
            '--inv-font-body' => $fontBody,
        ];
    }

    /**
     * Render inline CSS declaration string of locked custom properties for :root or container scope.
     *
     * @param  array<string, mixed>|null  $config
     */
    public function cssVariablesDeclaration(?array $config): string
    {
        $lines = [];
        foreach ($this->cssCustomProperties($config) as $property => $value) {
            $lines[] = "{$property}: {$value};";
        }

        return implode("\n", $lines);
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
        return $this->buildGoogleFontsUrl([
            $config['fontHeading'] ?? 'Playfair Display',
            $config['fontBody'] ?? 'Lexend Deca',
        ]);
    }

    /**
     * Construct Google Fonts CSS stylesheet URL covering all allowed studio fonts for live previews.
     */
    public function allAllowedFontsUrl(): string
    {
        return $this->buildGoogleFontsUrl([
            ...self::FONT_HEADINGS,
            ...self::FONT_BODIES,
        ]);
    }

    /**
     * Generate a harmonic wedding palette and best-matching template style from a primary hex color.
     *
     * @return array{
     *     mood: string,
     *     reason: string,
     *     blade_path: string,
     *     layout_label: string,
     *     category_slug: string,
     *     theme_config: array<string, string>
     * }
     */
    public function suggestTemplateForPrimaryColor(string $hexColor): array
    {
        $normalizedPrimary = $this->normalizeHex($hexColor, '#8B5E3C');
        [$r, $g, $b] = $this->hexToRgb($normalizedPrimary);
        [$h, $s, $l] = $this->rgbToHsl($r, $g, $b);

        $style = $this->classifyColorMood($h, $s, $l);

        // Soft pastel background keeps wedding typography legible without harsh white glare.
        $secondaryHue = $s < 12 ? 220.0 : $h;
        $secondarySat = $s < 12 ? 18.0 : min(max($s * 0.42, 18.0), 48.0);
        $secondaryColor = $this->hslToHex($secondaryHue, $secondarySat, 95.0);

        // Deep cool primaries pair cleanly with antique gold; warm or light tones shift harmoniously.
        $isDeepRoyalCool = $s >= 22 && $h >= 195 && $h <= 265 && $l <= 42;
        if ($isDeepRoyalCool) {
            $accentColor = '#D4AF37';
        } elseif ($s < 12) {
            $accentColor = '#C5A059';
        } else {
            $accentHue = fmod($h + 28.0, 360.0);
            $accentSat = min(max($s * 0.72, 40.0), 72.0);
            $accentLight = $l > 65 ? 48.0 : 58.0;
            $accentColor = $this->hslToHex($accentHue, $accentSat, $accentLight);
        }

        // Darken very bright pastel button backgrounds so white or dark CTA text remains sharp.
        $buttonColor = $l > 72
            ? $this->hslToHex($h, max($s, 35.0), 38.0)
            : $normalizedPrimary;
        $buttonTextColor = $this->contrastTextColor($buttonColor);

        $themeConfig = $this->resolveForRender([
            'primaryColor' => $normalizedPrimary,
            'secondaryColor' => $secondaryColor,
            'accentColor' => $accentColor,
            'buttonColor' => $buttonColor,
            'buttonTextColor' => $buttonTextColor,
            'fontHeading' => $style['fontHeading'],
            'fontBody' => $style['fontBody'],
            'buttonStyle' => $style['buttonStyle'],
            'backgroundPattern' => $style['backgroundPattern'],
            'sectionDivider' => $style['sectionDivider'],
        ]);

        return [
            'mood' => $style['mood'],
            'reason' => $style['reason'],
            'blade_path' => $style['blade_path'],
            'layout_label' => self::LAYOUTS[$style['blade_path']]['label'] ?? $style['blade_path'],
            'category_slug' => $style['category_slug'],
            'theme_config' => $themeConfig,
        ];
    }

    /**
     * Return curated wedding color palettes sorted by proximity to the given primary color.
     *
     * @return list<array{
     *     key: string,
     *     name: string,
     *     mood: string,
     *     blade_path: string,
     *     layout_label: string,
     *     category_slug: string,
     *     distance: float,
     *     is_close_match: bool,
     *     theme_config: array<string, string>
     * }>
     */
    public function curatedPalettePresets(?string $activePrimaryHex = null): array
    {
        $targetHex = $activePrimaryHex ? $this->normalizeHex($activePrimaryHex, '#8B5E3C') : null;
        $targetRgb = $targetHex ? $this->hexToRgb($targetHex) : null;

        $presets = [
            [
                'key' => 'ivory-klasik',
                'name' => 'Ivory Klasik Hangat',
                'mood' => 'Klasik Floral',
                'blade_path' => 'invitation-templates.classic-floral',
                'category_slug' => 'klasik',
                'theme_config' => [
                    'primaryColor' => '#8B5E3C',
                    'secondaryColor' => '#F5E6D3',
                    'accentColor' => '#D4A574',
                    'buttonColor' => '#8B5E3C',
                    'buttonTextColor' => '#FFFFFF',
                    'fontHeading' => 'Playfair Display',
                    'fontBody' => 'Lexend Deca',
                    'buttonStyle' => 'rounded',
                    'backgroundPattern' => 'floral-01',
                    'sectionDivider' => 'wave',
                ],
            ],
            [
                'key' => 'sage-botanical',
                'name' => 'Sage Botanical Garden',
                'mood' => 'Rustic Garden',
                'blade_path' => 'invitation-templates.rustic-garden',
                'category_slug' => 'floral',
                'theme_config' => [
                    'primaryColor' => '#3F624D',
                    'secondaryColor' => '#ECFDF5',
                    'accentColor' => '#84A98C',
                    'buttonColor' => '#3F624D',
                    'buttonTextColor' => '#FFFFFF',
                    'fontHeading' => 'Cormorant Garamond',
                    'fontBody' => 'Lato',
                    'buttonStyle' => 'pill',
                    'backgroundPattern' => 'botanical-01',
                    'sectionDivider' => 'curve',
                ],
            ],
            [
                'key' => 'royal-navy-gold',
                'name' => 'Royal Navy & Gold',
                'mood' => 'Royal & Adat',
                'blade_path' => 'invitation-templates.adat-nusantara',
                'category_slug' => 'adat-tradisional',
                'theme_config' => [
                    'primaryColor' => '#1E3A8A',
                    'secondaryColor' => '#EFF6FF',
                    'accentColor' => '#D4AF37',
                    'buttonColor' => '#1E3A8A',
                    'buttonTextColor' => '#FFFFFF',
                    'fontHeading' => 'Cormorant Garamond',
                    'fontBody' => 'Lexend Deca',
                    'buttonStyle' => 'rounded',
                    'backgroundPattern' => 'batik-01',
                    'sectionDivider' => 'arch',
                ],
            ],
            [
                'key' => 'dusty-rose',
                'name' => 'Dusty Rose Romantis',
                'mood' => 'Floral Romantis',
                'blade_path' => 'invitation-templates.classic-floral',
                'category_slug' => 'floral',
                'theme_config' => [
                    'primaryColor' => '#9D4E68',
                    'secondaryColor' => '#FDF2F5',
                    'accentColor' => '#E0A3B2',
                    'buttonColor' => '#9D4E68',
                    'buttonTextColor' => '#FFFFFF',
                    'fontHeading' => 'Playfair Display',
                    'fontBody' => 'Plus Jakarta Sans',
                    'buttonStyle' => 'pill',
                    'backgroundPattern' => 'floral-01',
                    'sectionDivider' => 'wave',
                ],
            ],
            [
                'key' => 'maroon-nusantara',
                'name' => 'Marun Emas Nusantara',
                'mood' => 'Adat Tradisional',
                'blade_path' => 'invitation-templates.adat-nusantara',
                'category_slug' => 'adat-tradisional',
                'theme_config' => [
                    'primaryColor' => '#7C2D12',
                    'secondaryColor' => '#FFFBEB',
                    'accentColor' => '#D97706',
                    'buttonColor' => '#7C2D12',
                    'buttonTextColor' => '#FFFFFF',
                    'fontHeading' => 'Merriweather',
                    'fontBody' => 'Lexend Deca',
                    'buttonStyle' => 'rounded',
                    'backgroundPattern' => 'batik-01',
                    'sectionDivider' => 'arch',
                ],
            ],
            [
                'key' => 'nordic-slate',
                'name' => 'Minimalis Nordic Slate',
                'mood' => 'Modern Minimalis',
                'blade_path' => 'invitation-templates.modern-minimalist',
                'category_slug' => 'minimalis',
                'theme_config' => [
                    'primaryColor' => '#1E293B',
                    'secondaryColor' => '#F8FAFC',
                    'accentColor' => '#64748B',
                    'buttonColor' => '#1E293B',
                    'buttonTextColor' => '#FFFFFF',
                    'fontHeading' => 'Lexend Deca',
                    'fontBody' => 'Inter',
                    'buttonStyle' => 'square',
                    'backgroundPattern' => 'minimal-dots',
                    'sectionDivider' => 'none',
                ],
            ],
            [
                'key' => 'emerald-champagne',
                'name' => 'Emerald & Champagne',
                'mood' => 'Elegan Mewah',
                'blade_path' => 'invitation-templates.rustic-garden',
                'category_slug' => 'klasik',
                'theme_config' => [
                    'primaryColor' => '#065F46',
                    'secondaryColor' => '#ECFDF5',
                    'accentColor' => '#C5A059',
                    'buttonColor' => '#065F46',
                    'buttonTextColor' => '#FFFFFF',
                    'fontHeading' => 'Lora',
                    'fontBody' => 'Plus Jakarta Sans',
                    'buttonStyle' => 'rounded',
                    'backgroundPattern' => 'botanical-01',
                    'sectionDivider' => 'arch',
                ],
            ],
            [
                'key' => 'terracotta-senja',
                'name' => 'Terracotta Senja',
                'mood' => 'Hangat Kontemporer',
                'blade_path' => 'invitation-templates.classic-floral',
                'category_slug' => 'modern',
                'theme_config' => [
                    'primaryColor' => '#B45309',
                    'secondaryColor' => '#FFF7ED',
                    'accentColor' => '#F59E0B',
                    'buttonColor' => '#B45309',
                    'buttonTextColor' => '#FFFFFF',
                    'fontHeading' => 'Lora',
                    'fontBody' => 'Lato',
                    'buttonStyle' => 'pill',
                    'backgroundPattern' => 'floral-01',
                    'sectionDivider' => 'curve',
                ],
            ],
        ];

        $enriched = array_map(function (array $preset) use ($targetRgb): array {
            $presetRgb = $this->hexToRgb($preset['theme_config']['primaryColor']);
            $distance = $targetRgb ? $this->rgbDistance($targetRgb, $presetRgb) : 0.0;

            return [
                'key' => $preset['key'],
                'name' => $preset['name'],
                'mood' => $preset['mood'],
                'blade_path' => $preset['blade_path'],
                'layout_label' => self::LAYOUTS[$preset['blade_path']]['label'] ?? $preset['blade_path'],
                'category_slug' => $preset['category_slug'],
                'distance' => round($distance, 1),
                'is_close_match' => $targetRgb !== null && $distance <= 115.0,
                'theme_config' => $this->resolveForRender($preset['theme_config']),
            ];
        }, $presets);

        if ($targetRgb !== null) {
            usort($enriched, fn (array $a, array $b): int => $a['distance'] <=> $b['distance']);
        }

        return $enriched;
    }

    /**
     * Build a Google Fonts stylesheet URL from a list of font family names.
     *
     * @param  list<string>  $fonts
     */
    private function buildGoogleFontsUrl(array $fonts): string
    {
        $families = collect($fonts)
            ->filter()
            ->unique()
            ->map(fn (string $font) => 'family='.str_replace(' ', '+', $font).':ital,wght@0,400;0,600;0,700;1,400');

        return 'https://fonts.googleapis.com/css2?'.$families->implode('&').'&display=swap';
    }

    /**
     * Map HSL hue, saturation, and lightness to the best-fitting invitation layout and style mood.
     *
     * @return array<string, string>
     */
    private function classifyColorMood(float $h, float $s, float $l): array
    {
        // Achromatic or muted slate tones align best with clean Nordic minimalism.
        if ($s < 16.0 || ($h >= 195.0 && $h <= 235.0 && $s <= 38.0)) {
            return [
                'mood' => 'Modern Minimalis',
                'reason' => 'Warna netral/slate bersih paling serasi dengan tata letak editorial minimalis dan garis modern.',
                'blade_path' => 'invitation-templates.modern-minimalist',
                'category_slug' => 'minimalis',
                'fontHeading' => 'Lexend Deca',
                'fontBody' => 'Plus Jakarta Sans',
                'buttonStyle' => 'square',
                'backgroundPattern' => 'minimal-dots',
                'sectionDivider' => 'none',
            ];
        }

        // Green & teal tones match botanical outdoor templates.
        if ($h >= 78.0 && $h <= 175.0) {
            return [
                'mood' => 'Rustic Botanical Natural',
                'reason' => 'Nuansa hijau alam selaras dengan motif daun botanical dan tipografi serif yang lapang.',
                'blade_path' => 'invitation-templates.rustic-garden',
                'category_slug' => 'floral',
                'fontHeading' => 'Cormorant Garamond',
                'fontBody' => 'Lato',
                'buttonStyle' => 'pill',
                'backgroundPattern' => 'botanical-01',
                'sectionDivider' => 'curve',
            ];
        }

        // Rich burgundy, deep brown, terracotta, or royal navy pair naturally with Nusantara / formal framing.
        if (($h <= 46.0 && $l <= 40.0) || ($h >= 340.0 && $l <= 42.0) || ($h >= 210.0 && $h <= 255.0 && $l <= 44.0)) {
            return [
                'mood' => 'Adat Nusantara & Royal',
                'reason' => 'Warna tegas dan pekat berpadu harmonis dengan aksen emas, ornamen Nusantara, dan bingkai lengkung.',
                'blade_path' => 'invitation-templates.adat-nusantara',
                'category_slug' => 'adat-tradisional',
                'fontHeading' => 'Cormorant Garamond',
                'fontBody' => 'Lexend Deca',
                'buttonStyle' => 'rounded',
                'backgroundPattern' => 'batik-01',
                'sectionDivider' => 'arch',
            ];
        }

        $isWarmClassic = $h >= 20.0 && $h <= 55.0;

        return [
            'mood' => $isWarmClassic ? 'Klasik Elegan Hangat' : 'Klasik Floral Romantis',
            'reason' => 'Palet hangat & romantis sangat cocok dengan bingkai simetris klasik, motif floral, dan divider gelombang.',
            'blade_path' => 'invitation-templates.classic-floral',
            'category_slug' => $isWarmClassic ? 'klasik' : 'floral',
            'fontHeading' => 'Playfair Display',
            'fontBody' => 'Lexend Deca',
            'buttonStyle' => 'rounded',
            'backgroundPattern' => 'floral-01',
            'sectionDivider' => 'wave',
        ];
    }

    private function normalizeHex(string $hexColor, string $fallback): string
    {
        $trimmed = trim($hexColor);

        return preg_match(self::HEX_COLOR_REGEX, $trimmed) ? strtoupper($trimmed) : $fallback;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function hexToRgb(string $hex): array
    {
        $clean = ltrim($this->normalizeHex($hex, '#8B5E3C'), '#');

        return [
            (int) hexdec(substr($clean, 0, 2)),
            (int) hexdec(substr($clean, 2, 2)),
            (int) hexdec(substr($clean, 4, 2)),
        ];
    }

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    private function rgbToHsl(int $r, int $g, int $b): array
    {
        $rf = $r / 255.0;
        $gf = $g / 255.0;
        $bf = $b / 255.0;

        $max = max($rf, $gf, $bf);
        $min = min($rf, $gf, $bf);
        $l = ($max + $min) / 2.0;
        $d = $max - $min;

        if ($d == 0.0) {
            return [0.0, 0.0, $l * 100.0];
        }

        $s = $l > 0.5 ? $d / (2.0 - $max - $min) : $d / ($max + $min);

        $h = match ($max) {
            $rf => ($gf - $bf) / $d + ($gf < $bf ? 6.0 : 0.0),
            $gf => ($bf - $rf) / $d + 2.0,
            default => ($rf - $gf) / $d + 4.0,
        };

        return [($h / 6.0) * 360.0, $s * 100.0, $l * 100.0];
    }

    private function hslToHex(float $h, float $s, float $l): string
    {
        $hNorm = fmod(fmod($h, 360.0) + 360.0, 360.0) / 360.0;
        $sNorm = min(max($s, 0.0), 100.0) / 100.0;
        $lNorm = min(max($l, 0.0), 100.0) / 100.0;

        if ($sNorm == 0.0) {
            $gray = (int) round($lNorm * 255.0);

            return sprintf('#%02X%02X%02X', $gray, $gray, $gray);
        }

        $q = $lNorm < 0.5 ? $lNorm * (1.0 + $sNorm) : $lNorm + $sNorm - ($lNorm * $sNorm);
        $p = 2.0 * $lNorm - $q;

        $r = $this->hueToChannel($p, $q, $hNorm + 1.0 / 3.0);
        $g = $this->hueToChannel($p, $q, $hNorm);
        $b = $this->hueToChannel($p, $q, $hNorm - 1.0 / 3.0);

        return sprintf('#%02X%02X%02X', (int) round($r * 255.0), (int) round($g * 255.0), (int) round($b * 255.0));
    }

    private function hueToChannel(float $p, float $q, float $t): float
    {
        if ($t < 0.0) {
            $t += 1.0;
        }
        if ($t > 1.0) {
            $t -= 1.0;
        }
        if ($t < 1.0 / 6.0) {
            return $p + ($q - $p) * 6.0 * $t;
        }
        if ($t < 0.5) {
            return $q;
        }
        if ($t < 2.0 / 3.0) {
            return $p + ($q - $p) * (2.0 / 3.0 - $t) * 6.0;
        }

        return $p;
    }

    private function contrastTextColor(string $hexBackground): string
    {
        [$r, $g, $b] = $this->hexToRgb($hexBackground);
        $perceivedLuminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255.0;

        return $perceivedLuminance > 0.62 ? '#080C1A' : '#FFFFFF';
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $a
     * @param  array{0: int, 1: int, 2: int}  $b
     */
    private function rgbDistance(array $a, array $b): float
    {
        return sqrt(
            (($a[0] - $b[0]) ** 2)
            + (($a[1] - $b[1]) ** 2)
            + (($a[2] - $b[2]) ** 2)
        );
    }

    /**
     * Provide realistic sample Indonesian wedding data for admin and catalog previews.
     *
     * @return array<string, mixed>
     */
    public function dummyInvitationData(): array
    {
        $sampleDate = now()->addDays(30)->setTime(8, 0);
        $formattedDate = $sampleDate->locale('id')->translatedFormat('l, d F Y');

        return [
            'guest_name' => 'Bapak/Ibu Tamu Kehormatan',
            'groom_name' => 'Raka Pratama',
            'bride_name' => 'Dina Lestari',
            'groom_parents' => 'Putra dari Bpk. Hendra Wijaya & Ibu Siti Aminah',
            'bride_parents' => 'Putri dari Bpk. Agus Santoso & Ibu Dewi Kurnia',
            'quote' => 'Dan di antara tanda-tanda kebesaran-Nya ialah Dia menciptakan pasangan-pasangan untukmu agar kamu cenderung dan merasa tenteram kepadanya.',
            'primary_event_date' => $formattedDate,
            'primary_event_location' => 'Jakarta Selatan',
            'countdown' => [
                'status' => 'upcoming',
                'label' => 'Menuju Akad Nikah',
                'event_title' => 'Akad Nikah',
                'target_iso' => $sampleDate->toIso8601String(),
                'target_date_label' => $formattedDate.' • 08:00 - 10:00 WIB',
                'days' => 30,
                'hours' => 0,
                'minutes' => 0,
                'seconds' => 0,
            ],
            'events' => [
                [
                    'type' => 'akad',
                    'title' => 'Akad Nikah',
                    'date' => $formattedDate,
                    'time' => '08:00 - 10:00 WIB',
                    'venue' => 'Masjid Agung Al-Azhar',
                    'address' => 'Jl. Sisingamangaraja No. 1, Kebayoran Baru, Jakarta Selatan',
                    'maps_embed_url' => null,
                    'maps_external_url' => 'https://www.google.com/maps/search/?api=1&query=-6.2353,106.7989',
                ],
                [
                    'type' => 'resepsi',
                    'title' => 'Resepsi Pernikahan',
                    'date' => $formattedDate,
                    'time' => '11:00 - 14:00 WIB',
                    'venue' => 'Balai Kartini Grand Ballroom',
                    'address' => 'Jl. Gatot Subroto Kav. 37, Kuningan, Jakarta Selatan',
                    'maps_embed_url' => null,
                    'maps_external_url' => 'https://www.google.com/maps/search/?api=1&query=-6.2371,106.8271',
                ],
            ],
            'love_story' => [
                ['year' => 'Mei 2022', 'date_label' => '14 Mei 2022', 'title' => 'Pertama Bertemu', 'story' => 'Dipertemukan dalam proyek kolaborasi kampus di Yogyakarta.'],
                ['year' => 'Agustus 2025', 'date_label' => '17 Agustus 2025', 'title' => 'Lamaran Keluarga', 'story' => 'Mengikat janji suci di hadapan kedua keluarga besar.'],
            ],
            'gift_info' => [
                ['type' => 'bank', 'provider' => 'Bank BCA', 'account_number' => '1234567890', 'account_name' => 'Dina Lestari'],
                ['type' => 'ewallet', 'provider' => 'GoPay', 'account_number' => '081234567890', 'account_name' => 'Raka Pratama'],
            ],
            'gallery' => [],
            'wishes' => [
                ['name' => 'Nadia Putri', 'attendance' => 'Hadir', 'message' => 'Selamat menempuh hidup baru Dina & Raka! Semoga sakinah mawaddah warahmah.'],
                ['name' => 'Bima Sakti', 'attendance' => 'Hadir', 'message' => 'Lancar sampai hari H, doa terbaik untuk keluarga kecil kalian nanti.'],
            ],
        ];
    }
}
