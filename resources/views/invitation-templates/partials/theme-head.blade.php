@php
    $themeService = app(\App\Services\ThemeConfigService::class);
    $resolvedTheme = $themeService->resolveForRender($themeConfig ?? []);
    $cssProperties = $themeService->cssCustomProperties($resolvedTheme);
    $patternCss = $themeService->patternCss($resolvedTheme);
    $googleFontsUrl = $themeService->googleFontsUrl($resolvedTheme);
@endphp

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="{{ $googleFontsUrl }}" rel="stylesheet">
@if (filled($ogDescription ?? null))
    <meta name="description" content="{{ $ogDescription }}">
    <meta property="og:title" content="{{ $pageTitle ?? ($template->name ?? 'Undangan Pernikahan') }}">
    <meta property="og:description" content="{{ $ogDescription }}">
@endif
@if (filled($ogImage ?? null))
    <meta property="og:image" content="{{ $ogImage }}">
@endif
@vite(['resources/css/app.css', 'resources/js/app.js'])

<style>
    :root {
@foreach ($cssProperties as $cssProp => $cssValue)
        {{ $cssProp }}: {!! $cssValue !!};
@endforeach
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
