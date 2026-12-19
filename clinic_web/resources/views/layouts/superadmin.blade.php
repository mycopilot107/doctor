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
<body>
    @php
        $authUser = auth()->user();
        $saLinks = [
            'Overview' => [
                ['Dashboard', 'superadmin.dashboard', 'superadmin.dashboard'],
            ],
            'Platform' => [
                ['Clinics', 'superadmin.clinics.index', 'superadmin.clinics.*'],
                ['Plans', 'superadmin.plans.index', 'superadmin.plans.*'],
                ['Subscriptions', 'superadmin.subscriptions.index', 'superadmin.subscriptions.*'],
                ['Payments', 'superadmin.payments.index', 'superadmin.payments.*'],
                ['Reports', 'superadmin.reports.index', 'superadmin.reports.*'],
                ['Audit Logs', 'superadmin.audit-logs.index', 'superadmin.audit-logs.*'],
            ],
            'Content & support' => [
                ['Support Tickets', 'superadmin.tickets.index', 'superadmin.tickets.*'],
                ['CMS Pages', 'superadmin.cms-pages.index', 'superadmin.cms-pages.*'],
            ],
            'Configuration' => [
                ['System Settings', 'superadmin.settings.edit', 'superadmin.settings.*'],
                ['Notification Settings', 'superadmin.notification-settings.edit', 'superadmin.notification-settings.*'],
                ['Profile', 'superadmin.profile.show', 'superadmin.profile.*'],
            ],
        ];
    @endphp

    <aside class="sa-sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="saSidebar" aria-labelledby="saSidebarLabel">
        <div class="d-flex align-items-center justify-content-between">
            <a href="{{ route('superadmin.dashboard') }}" class="sa-brand flex-grow-1" id="saSidebarLabel">
                {{ config('app.name') }} <span>Admin</span>
            </a>
            <button type="button" class="btn-close btn-close-white d-lg-none me-3" data-bs-dismiss="offcanvas"
                    data-bs-target="#saSidebar" aria-label="Close"></button>
        </div>

        <nav class="pb-4">
            @foreach ($saLinks as $group => $links)
                <div class="sa-nav-label">{{ $group }}</div>
                @foreach ($links as [$label, $route, $pattern])
                    <a href="{{ route($route) }}" class="sa-link {{ request()->routeIs($pattern) ? 'active' : '' }}"
                       @if (request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            @endforeach
        </nav>
    </aside>

    <div class="sa-main">
        <header class="sa-topbar d-flex align-items-center gap-3 px-3 px-lg-4 py-2">
            <button class="btn btn-outline-secondary btn-sm d-lg-none" type="button" data-bs-toggle="offcanvas"
                    data-bs-target="#saSidebar" aria-controls="saSidebar" aria-label="Toggle navigation">
                &#9776;
            </button>

            <h1 class="h5 mb-0 me-auto">@yield('title', 'Dashboard')</h1>

            @if ($authUser)
                <a href="{{ route('superadmin.profile.show') }}" class="small text-decoration-none text-body d-none d-sm-inline">
                    {{ $authUser->name }}
                    <span class="badge text-bg-secondary ms-1">{{ $authUser->role->label() }}</span>
                </a>
                <form method="POST" action="{{ route('logout') }}" class="m-0">
                    @csrf
                    <button type="submit" class="btn btn-outline-secondary btn-sm">Sign out</button>
                </form>
            @endif
        </header>

        <main class="sa-content">
            @if (session('status'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('status') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>

    @stack('scripts')
</body>
</html>
