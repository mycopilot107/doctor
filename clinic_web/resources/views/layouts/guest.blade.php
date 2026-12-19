<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @section('robots', 'noindex,nofollow')
    @include('layouts.partials.seo')
    @vite(['resources/css/app.scss', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="bg-light">
    <main class="container">
        <div class="row justify-content-center align-items-center min-vh-100">
            <div class="col-12 col-sm-10 col-md-7 col-lg-5 col-xl-4">
                <div class="text-center mb-4">
                    <h1 class="h3 fw-semibold mb-1">{{ config('app.name') }}</h1>
                    <p class="text-secondary mb-0">Clinic management software for doctors and staff</p>
                </div>

                <div class="card shadow-sm border-0">
                    <div class="card-body p-4">
                        @if (session('status'))
                            <div class="alert alert-success" role="alert">{{ session('status') }}</div>
                        @endif

                        @yield('content')
                    </div>
                </div>

                <div class="small mt-3 d-flex justify-content-center">
                    @include('layouts.partials.legal-links')
                </div>
            </div>
        </div>
    </main>

    @stack('scripts')
</body>
</html>
