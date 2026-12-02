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
