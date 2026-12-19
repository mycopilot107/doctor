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
<body class="clinic-shell">
    @php
        $authUser = auth()->user();
        $clinic = $authUser->clinic;
        $isOwner = $authUser->isClinicOwner();
        $canSettings = $authUser->can('manage-clinic-settings');
        $canManageDoctors = $authUser->can('viewAny', \App\Models\Doctor::class);

        // The plan decides which features are unlocked; locked links stay
        // visible (with a lock) so users can see what an upgrade adds.
        $currentSubscription = $clinic ? app(\App\Services\Subscription\SubscriptionService::class)->currentFor($clinic) : null;
        $currentPlan = $currentSubscription?->grantsAccess() ? $currentSubscription->plan : null;
        $featureLocked = fn (?string $feature): bool => $feature !== null && ! ($currentPlan?->hasFeature(\App\Enums\PlanFeature::from($feature)) ?? false);

        // [label, route, active route patterns, visible, plan feature]
        $clinicLinks = [
            'Overview' => [
                ['Dashboard', 'clinic.dashboard', ['clinic.dashboard'], true],
                ['OPD Queue', 'clinic.opd.index', ['clinic.opd.*'], $authUser->hasPermission('appointments.view')],
            ],
            'Clinical' => [
                ['Patients', 'clinic.patients.index', ['clinic.patients.*'], $authUser->hasPermission('patients.view')],
                ['Appointments', 'clinic.appointments.index', ['clinic.appointments.index', 'clinic.appointments.create', 'clinic.appointments.show', 'clinic.appointments.edit'], $authUser->hasPermission('appointments.view')],
                ['Calendar', 'clinic.appointments.calendar', ['clinic.appointments.calendar'], $authUser->hasPermission('appointments.view')],
                ['Consultations', 'clinic.consultations.index', ['clinic.consultations.*'], $authUser->hasPermission('consultations.view')],
                ['Prescriptions', 'clinic.prescriptions.index', ['clinic.prescriptions.*'], $authUser->hasPermission('prescriptions.view'), 'prescriptions'],
            ],
            'Doctors' => [
                ['Doctors', 'clinic.doctors.index', ['clinic.doctors.*'], $canManageDoctors],
                ['Leaves', 'clinic.leaves.index', ['clinic.leaves.*'], $canManageDoctors, 'advanced_clinic_features'],
            ],
            'Admin' => [
                ['Staff', 'clinic.staff.index', ['clinic.staff.*'], $isOwner, 'staff_management'],
                ['Billing', 'clinic.invoices.index', ['clinic.invoices.*'], $authUser->hasPermission('billing.view'), 'billing'],
                ['Reports', 'clinic.reports.index', ['clinic.reports.*'], $authUser->hasPermission('reports.view'), 'reports'],
                ['Clinic Profile', 'clinic.profile.edit', ['clinic.profile.*'], $canSettings],
                ['Holidays', 'clinic.holidays.index', ['clinic.holidays.*'], $canSettings, 'advanced_clinic_features'],
                ['Messages', 'clinic.notifications.index', ['clinic.notifications.*'], $authUser->hasPermission('notifications.view'), 'whatsapp_reminders'],
                ['Notification Settings', 'clinic.notification-settings.edit', ['clinic.notification-settings.*'], $authUser->hasPermission('notifications.settings'), 'whatsapp_reminders'],
                ['Subscription', 'clinic.subscription.show', ['clinic.subscription.*'], $isOwner],
            ],
        ];
    @endphp

    <aside class="sa-sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="clinicSidebar" aria-labelledby="clinicSidebarLabel">
        <div class="d-flex align-items-center justify-content-between">
            <a href="{{ route('clinic.dashboard') }}" class="sa-brand flex-grow-1" id="clinicSidebarLabel">
                {{ config('app.name') }} <span>Clinic</span>
            </a>
            <button type="button" class="btn-close btn-close-white d-lg-none me-3" data-bs-dismiss="offcanvas"
                    data-bs-target="#clinicSidebar" aria-label="Close"></button>
        </div>

        <nav class="pb-4">
            @foreach ($clinicLinks as $group => $links)
                @php($visibleLinks = array_filter($links, fn (array $link): bool => $link[3]))
                @continue(count($visibleLinks) === 0)

                <div class="sa-nav-label">{{ $group }}</div>
                @foreach ($visibleLinks as $link)
                    @php([$label, $route, $patterns, , $feature] = array_pad($link, 5, null))
                    @php($isActive = request()->routeIs(...$patterns))
                    @php($isLocked = $featureLocked($feature))
                    <a href="{{ route($route) }}" class="sa-link {{ $isActive ? 'active' : '' }}"
                       @if ($isActive) aria-current="page" @endif
                       @if ($isLocked) title="Not included in your plan" @endif>{{ $label }}@if ($isLocked) <span class="ms-1 opacity-75" aria-label="Locked">&#128274;</span>@endif</a>
                @endforeach
            @endforeach
        </nav>
    </aside>

    <div class="sa-main">
        <header class="sa-topbar d-flex align-items-center gap-3 px-3 px-lg-4 py-2 d-print-none">
            <button class="btn btn-outline-secondary btn-sm d-lg-none" type="button" data-bs-toggle="offcanvas"
                    data-bs-target="#clinicSidebar" aria-controls="clinicSidebar" aria-label="Toggle navigation">
                &#9776;
            </button>

            <h1 class="h5 mb-0 me-auto">@yield('title', 'Dashboard')</h1>

            @if ($clinic)
                <div class="d-none d-md-flex align-items-center gap-2 small fw-semibold text-body-secondary">
                    @if ($clinic->logoUrl())
                        <img src="{{ $clinic->logoUrl() }}" alt="" class="clinic-logo-sm">
                    @endif
                    {{ $clinic->name }}
                </div>
            @endif

            <span class="small d-none d-sm-inline">
                {{ $authUser->name }}
                <span class="badge text-bg-secondary ms-1">{{ $authUser->role->label() }}</span>
            </span>
            <form method="POST" action="{{ route('logout') }}" class="m-0">
                @csrf
                <button type="submit" class="btn btn-outline-secondary btn-sm">Sign out</button>
            </form>
        </header>

        <main class="sa-content">
            @unless (request()->routeIs('clinic.subscription.*'))
                @include('layouts.partials.subscription-banner', ['subscription' => $currentSubscription, 'isOwner' => $isOwner])
            @endunless

            @if (session('status'))
                <div class="alert alert-success alert-dismissible fade show d-print-none" role="alert">
                    {{ session('status') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger d-print-none" role="alert">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    @if (session('upgrade_prompt') && $isOwner)
                        <a href="{{ route('clinic.subscription.show') }}" class="btn btn-sm btn-primary mt-2">View plans &amp; upgrade</a>
                    @endif
                </div>
            @endif

            @yield('content')
        </main>
    </div>

    @include('layouts.partials.confirm-modal')

    @stack('scripts')
</body>
</html>
