<?php

use App\Http\Middleware\EnsureActiveSubscription;
use App\Http\Middleware\EnsureClinicUser;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsurePlanFeature;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetTenantContext;
use App\Support\TenantContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware(['web', 'auth', 'superadmin', 'tenant'])
                ->prefix('superadmin')
                ->name('superadmin.')
                ->group(base_path('routes/superadmin.php'));

            Route::middleware(['web', 'auth', 'clinic', 'tenant'])
                ->prefix('clinic')
                ->name('clinic.')
                ->group(base_path('routes/clinic.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant' => SetTenantContext::class,
            'superadmin' => EnsureSuperAdmin::class,
            'clinic' => EnsureClinicUser::class,
            'subscribed' => EnsureActiveSubscription::class,
            'permission' => EnsurePermission::class,
            'plan.feature' => EnsurePlanFeature::class,
        ]);

        $middleware->append(SecurityHeaders::class);
        $middleware->web(append: [EnsureUserIsActive::class]);

        // The tenant must be resolved before route model binding runs, so the
        // BelongsToClinic scope also applies to bound models ({patient}, ...).
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: SetTenantContext::class,
        );

        // Razorpay calls this endpoint server-to-server; it is authenticated
        // by its HMAC signature instead of a CSRF token.
        $middleware->validateCsrfTokens(except: [
            'webhooks/razorpay',
            'webhooks/whatsapp',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // IDs only: request input is never logged because it may hold patient data.
        $exceptions->context(fn (): array => rescue(fn (): array => array_filter([
            'user_id' => auth()->hasUser() ? auth()->id() : null,
            'clinic_id' => app(TenantContext::class)->id(),
            'url' => app()->runningInConsole() ? null : request()->method().' '.request()->path(),
        ]), [], false));
    })->create();
