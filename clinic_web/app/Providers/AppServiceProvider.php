<?php

namespace App\Providers;

use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\User;
use App\Policies\AppointmentPolicy;
use App\Policies\ConsultationPolicy;
use App\Policies\DoctorPolicy;
use App\Policies\InvoicePolicy;
use App\Policies\PatientPolicy;
use App\Policies\PrescriptionPolicy;
use App\Policies\StaffPolicy;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TenantContext::class, fn (): TenantContext => new TenantContext);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        $this->configureProduction();

        // Surface N+1 queries: tests fail on them, local development logs them.
        Model::preventLazyLoading(! $this->app->isProduction());

        if (! $this->app->runningUnitTests()) {
            Model::handleLazyLoadingViolationUsing(fn (Model $model, string $relation) => Log::warning(
                'N+1 query: lazy loaded ['.$relation.'] on ['.$model::class.'].',
            ));
        }

        Password::defaults(fn (): Password => Password::min(8)->letters()->numbers()->max(72));

        $this->configureRateLimiting();
        $this->registerDateRangeMacros();

        Gate::policy(User::class, StaffPolicy::class);
        Gate::policy(Patient::class, PatientPolicy::class);
        Gate::policy(Appointment::class, AppointmentPolicy::class);
        Gate::policy(Consultation::class, ConsultationPolicy::class);
        Gate::policy(Prescription::class, PrescriptionPolicy::class);
        Gate::policy(Invoice::class, InvoicePolicy::class);
        Gate::policy(Doctor::class, DoctorPolicy::class);

        // Billing portal: only the clinic owner manages the subscription.
        Gate::define('manage-subscription', fn (User $user): bool => $user->isClinicOwner());

        // Clinic profile, holidays and other clinic-wide settings.
        Gate::define(
            'manage-clinic-settings',
            fn (User $user): bool => $user->isClinicOwner() || $user->hasPermission('settings.manage'),
        );
    }

    /**
     * HTTPS-only URLs, refuse migrate:fresh / db:wipe style commands, and
     * trust the configured reverse proxies for client IP and scheme.
     */
    private function configureProduction(): void
    {
        URL::forceHttps($this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());

        $trustedProxies = config('security.trusted_proxies');

        if (filled($trustedProxies)) {
            TrustProxies::at($trustedProxies === '*' ? '*' : array_map('trim', explode(',', $trustedProxies)));
        }
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute((int) config('security.api_rate_limit', 120))
            ->by($request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip()));
    }

    /**
     * Index-friendly replacements for whereDate(): compare the raw column
     * against day boundaries instead of wrapping it in DATE(), which stops
     * MySQL from using indexes on date and datetime columns. Unparseable
     * input matches nothing rather than erroring.
     */
    private function registerDateRangeMacros(): void
    {
        $parseDay = static function (mixed $date): ?CarbonImmutable {
            if ($date instanceof \DateTimeInterface) {
                return CarbonImmutable::instance($date)->startOfDay();
            }

            if (! is_string($date) || trim($date) === '') {
                return null;
            }

            return rescue(fn (): CarbonImmutable => CarbonImmutable::parse($date)->startOfDay(), null, false);
        };

        QueryBuilder::macro('whereDateFrom', function (string $column, mixed $date) use ($parseDay): QueryBuilder {
            /** @var QueryBuilder $this */
            $day = $parseDay($date);

            return $day === null
                ? $this->whereRaw('1 = 0')
                : $this->where($column, '>=', $day->toDateString());
        });

        QueryBuilder::macro('whereDateTo', function (string $column, mixed $date) use ($parseDay): QueryBuilder {
            /** @var QueryBuilder $this */
            $day = $parseDay($date);

            return $day === null
                ? $this->whereRaw('1 = 0')
                : $this->where($column, '<', $day->addDay()->toDateString());
        });

        QueryBuilder::macro('whereOnDate', function (string $column, mixed $date): QueryBuilder {
            /** @var QueryBuilder $this */
            return $this->whereDateFrom($column, $date)->whereDateTo($column, $date);
        });
    }
}
