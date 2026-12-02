@php
    $themeService = app(\App\Services\ThemeConfigService::class);
    $resolvedTheme = $themeService->resolveForRender($themeConfig ?? []);
    $buttonRadius = $themeService->buttonBorderRadius($resolvedTheme);
    $patternCss = $themeService->patternCss($resolvedTheme);
    $googleFontsUrl = $themeService->googleFontsUrl($resolvedTheme);
@endphp

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="{{ $googleFontsUrl }}" rel="stylesheet">
@vite(['resources/css/app.css', 'resources/js/app.js'])

<style>
    :root {
        --inv-primary: {{ $resolvedTheme['primaryColor'] }};
        --inv-secondary: {{ $resolvedTheme['secondaryColor'] }};
        --inv-accent: {{ $resolvedTheme['accentColor'] }};
        --inv-btn-bg: {{ $resolvedTheme['buttonColor'] }};
        --inv-btn-text: {{ $resolvedTheme['buttonTextColor'] }};
        --inv-btn-radius: {{ $buttonRadius }};
        --inv-font-heading: '{{ $resolvedTheme['fontHeading'] }}', Georgia, serif;
        --inv-font-body: '{{ $resolvedTheme['fontBody'] }}', sans-serif;
    }

    .inv-body {
        font-family: var(--inv-font-body);
        background-color: #E5E7EB;
        color: #1F2937;
    }

    .inv-canvas {
        background-color: #FFFFFF;
        {!! $patternCss !!}
    }

    .inv-heading {
        font-family: var(--inv-font-heading);
    }

    .inv-btn {
        background-color: var(--inv-btn-bg);
        color: var(--inv-btn-text);
        border-radius: var(--inv-btn-radius);
    }

    .inv-divider-arch {
        border-top-left-radius: 9999px;
        border-top-right-radius: 9999px;
    }
</style>
