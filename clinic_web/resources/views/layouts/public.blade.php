<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') - {{ config('app.name') }}</title>
    @hasSection('description')
        <meta name="description" content="@yield('description')">
    @endif
    @vite(['resources/css/app.scss', 'resources/js/app.js'])
</head>
<body class="bg-light">
    <nav class="navbar bg-white border-bottom">
        <div class="container">
            <a class="navbar-brand fw-semibold" href="{{ route('home') }}">{{ config('app.name') }}</a>
            <a class="btn btn-outline-primary btn-sm" href="{{ route('login') }}">Sign in</a>
        </div>
    </nav>

    <main class="container py-4 py-md-5">
        <div class="row justify-content-center">
            <div class="col-12 col-lg-9 col-xl-8">
                @yield('content')
            </div>
        </div>
    </main>

    <footer class="border-top bg-white py-3">
        <div class="container small text-secondary d-flex flex-wrap gap-3 justify-content-between">
            <span>&copy; {{ now()->year }} {{ config('legal.company_name') }}</span>
            @include('layouts.partials.legal-links')
        </div>
    </footer>
</body>
</html>
