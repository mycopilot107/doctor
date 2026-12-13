<?php

namespace App\Http\Middleware;

use App\Enums\PlanFeature;
use App\Exceptions\PlanRestrictedException;
use App\Models\User;
use App\Services\Subscription\PlanAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks routes whose feature is not part of the clinic's plan:
 * ->middleware('plan.feature:prescriptions')
 *
 * Runs after "subscribed". API callers get a 402 JSON response with code
 * "plan_feature_unavailable"; web users are sent to the plans page (owners)
 * or back to the dashboard (everyone else) with an upgrade message.
 */
class EnsurePlanFeature
{
    public function __construct(private readonly PlanAccessService $plans) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null || $user->isSuperAdmin() || $user->clinic === null) {
            return $next($request);
        }

        $planFeature = PlanFeature::from($feature);

        if ($this->plans->hasFeature($user->clinic, $planFeature)) {
            return $next($request);
        }

        $exception = PlanRestrictedException::featureUnavailable($planFeature->value, $planFeature->label());

        if ($request->expectsJson() || $request->is('api/*')) {
            return $exception->render($request);
        }

        if ($user->isClinicOwner()) {
            return redirect()
                ->route('clinic.subscription.show', ['feature' => $planFeature->value])
                ->withErrors(['plan' => $exception->getMessage()]);
        }

        return redirect()
            ->route('clinic.dashboard')
            ->withErrors(['plan' => "{$planFeature->label()} is not included in your clinic's plan. Please ask the clinic owner to upgrade."]);
    }
}
