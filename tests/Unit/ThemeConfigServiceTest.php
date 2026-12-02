<?php

use App\Services\ThemeConfigService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

test('theme config service validates valid hex colors, fonts, and normalizes uppercase hex', function () {
    $service = app(ThemeConfigService::class);
    $payload = $service->defaultConfig();
    $payload['primaryColor'] = '#165dff';
    $payload['buttonStyle'] = 'pill';

    $validated = $service->validateArray($payload);

    expect($validated['primaryColor'])->toBe('#165DFF')
        ->and($validated['buttonStyle'])->toBe('pill')
        ->and($service->buttonBorderRadius($validated))->toBe('9999px');
});

test('theme config service rejects malformed json and css injection payloads', function () {
    $service = app(ThemeConfigService::class);

    expect(fn () => $service->parseJsonAndValidate('{invalid json'))
        ->toThrow(ValidationException::class);

    $injected = $service->defaultConfig();
    $injected['primaryColor'] = 'red; background-image: url(https://evil.test)';

    expect(fn () => $service->parseJsonAndValidate((string) json_encode($injected)))
        ->toThrow(ValidationException::class);

    $badFont = $service->defaultConfig();
    $badFont['fontHeading'] = 'Comic Sans Malicious';

    expect(fn () => $service->validateArray($badFont))
        ->toThrow(ValidationException::class);
});

test('theme config service restricts blade paths to safe registered invitation templates', function () {
    $service = app(ThemeConfigService::class);

    expect($service->isValidBladePath('invitation-templates.classic-floral'))->toBeTrue()
        ->and($service->isValidBladePath('invitation-templates.modern-minimalist'))->toBeTrue()
        ->and($service->isValidBladePath('layouts.app'))->toBeFalse()
        ->and($service->isValidBladePath('../secrets'))->toBeFalse();
});

test('theme config service suggests harmonious template settings and sorts presets by primary color', function () {
    $service = app(ThemeConfigService::class);

    $botanical = $service->suggestTemplateForPrimaryColor('#3f624d');
    expect($botanical['blade_path'])->toBe('invitation-templates.rustic-garden')
        ->and($botanical['category_slug'])->toBe('floral')
        ->and($botanical['theme_config']['primaryColor'])->toBe('#3F624D')
        ->and($botanical['theme_config']['backgroundPattern'])->toBe('botanical-01')
        ->and($service->validateArray($botanical['theme_config']))->toBe($botanical['theme_config']);

    $slateMinimal = $service->suggestTemplateForPrimaryColor('#334155');
    expect($slateMinimal['blade_path'])->toBe('invitation-templates.modern-minimalist')
        ->and($slateMinimal['theme_config']['buttonStyle'])->toBe('square')
        ->and($slateMinimal['theme_config']['backgroundPattern'])->toBe('minimal-dots');

    $brightPastel = $service->suggestTemplateForPrimaryColor('#F9A8D4');
    expect($brightPastel['theme_config']['buttonColor'])->not->toBe('#F9A8D4')
        ->and($service->validateArray($brightPastel['theme_config']))->toBe($brightPastel['theme_config']);

    $presets = $service->curatedPalettePresets('#1E3A8A');
    expect($presets[0]['key'])->toBe('royal-navy-gold')
        ->and($presets[0]['distance'])->toBe(0.0)
        ->and($presets[0]['is_close_match'])->toBeTrue();

    expect($service->allAllowedFontsUrl())
        ->toContain('Playfair+Display')
        ->toContain('Cormorant+Garamond')
        ->toContain('Plus+Jakarta+Sans');
});
