@php
    $appName = config('app.name');
    // Inline @section values are already escaped; decode before printing so
    // titles such as "Terms & Conditions" are not escaped twice.
    $decode = fn (string $value): string => html_entity_decode(trim($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $pageTitle = $decode($__env->yieldContent('title', $appName));
    $fullTitle = $pageTitle === '' || $pageTitle === $appName
        ? $appName
        : (str_contains($pageTitle, $appName) ? $pageTitle : $pageTitle.' | '.$appName);
    $description = $decode($__env->yieldContent('description', config('seo.default_description')));
    $canonical = $decode($__env->yieldContent('canonical', url()->current()));
    $robots = $decode($__env->yieldContent('robots', 'index,follow'));
    $ogType = $decode($__env->yieldContent('og_type', 'website'));
@endphp
    <title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ $description }}">
    <meta name="robots" content="{{ $robots }}">
    <link rel="canonical" href="{{ $canonical }}">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <meta property="og:site_name" content="{{ $appName }}">
    <meta property="og:type" content="{{ $ogType }}">
    <meta property="og:title" content="{{ $fullTitle }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:locale" content="{{ config('seo.locale') }}">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="{{ $fullTitle }}">
    <meta name="twitter:description" content="{{ $description }}">
    @stack('seo')
