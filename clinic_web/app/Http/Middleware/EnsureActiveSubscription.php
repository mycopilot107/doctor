<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Subscription\SubscriptionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks clinic users whose clinic has no live subscription.
 *
 * Super admins are exempt. The billing / subscription routes are never
 * wrapped in this middleware (and are skipped here as a safety net), so a
 * clinic owner can always reach them to renew.
 */
class EnsureActiveSubscription
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null || $user->isSuperAdmin()) {
            return $next($request);
        }

        if ($request->routeIs('clinic.subscription.*', 'api.v1.subscription.*')) {
            return $next($request);
        }

        $clinic = $user->clinic;

        if ($clinic === null) {
            abort(403, 'This area is restricted to clinic users.');
        }

        if (! $clinic->status->canAccess()) {
            abort(403, 'Your clinic account is suspended. Please contact support.');
        }

        if ($this->subscriptions->hasAccess($clinic)) {
            return $next($request);
        }

        $message = 'Your clinic subscription is inactive.';

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => $message.($user->isClinicOwner() ? ' Please renew your plan.' : ' Please contact the clinic owner.'),
                'code' => 'subscription_inactive',
            ], 402);
        }

        if ($user->isClinicOwner()) {
            return redirect()
                ->route('clinic.subscription.show')
                ->withErrors(['subscription' => $message.' Choose a plan to continue.']);
        }

        abort(403, $message.' Please contact the clinic owner.');
    }
}
