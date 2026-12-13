<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Enums\ClinicStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $totalClinics = Clinic::count();
        $activeClinics = Clinic::where('status', ClinicStatus::Active)->count();

        $renewals = Subscription::withoutGlobalScopes()
            ->with(['clinic', 'plan'])
            ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Trial->value])
            ->whereBetween('ends_at', [now(), now()->addDays(30)])
            ->orderBy('ends_at')
            ->get();

        $expired = Subscription::withoutGlobalScopes()
            ->with(['clinic', 'plan'])
            ->where('status', SubscriptionStatus::Expired->value);

        return view('superadmin.dashboard', [
            'stats' => [
                'total_clinics' => $totalClinics,
                'active_clinics' => $activeClinics,
                'inactive_clinics' => $totalClinics - $activeClinics,
                'total_doctors' => max(
                    Doctor::withoutGlobalScopes()->count(),
                    User::where('role', UserRole::Doctor)->count(),
                ),
                'total_patients' => Patient::withoutGlobalScopes()->count(),
                'total_appointments' => Appointment::withoutGlobalScopes()->count(),
                'mrr' => $this->monthlyRecurringRevenue(),
                'renewals_due' => $renewals->count(),
                'expired_subscriptions' => (clone $expired)->count(),
            ],
            'chart' => $this->chartData(),
            'recentClinics' => Clinic::withCount('users')->latest()->limit(8)->get(),
            'renewals' => $renewals->take(10),
            'expired' => $expired->latest('ends_at')->limit(10)->get(),
        ]);
    }

    /**
     * Sum of the monthly value of every Active subscription (yearly plans
     * are normalised to price_yearly / 12).
     */
    private function monthlyRecurringRevenue(): float
    {
        return Subscription::withoutGlobalScopes()
            ->with('plan')
            ->where('status', SubscriptionStatus::Active->value)
            ->get()
            ->sum(function (Subscription $subscription): float {
                $plan = $subscription->plan;

                if ($plan === null) {
                    return 0.0;
                }

                if ($subscription->billing_cycle === 'yearly' && $plan->price_yearly !== null) {
                    return (float) $plan->price_yearly / 12;
                }

                return (float) $plan->price_monthly;
            });
    }

    /**
     * Last six months of new clinics and paid transaction amounts.
     *
     * @return array{labels: array<int, string>, clinics: array<int, int>, revenue: array<int, float>}
     */
    private function chartData(): array
    {
        $months = collect(range(5, 0))->map(fn (int $ago): Carbon => now()->startOfMonth()->subMonths($ago));

        $clinics = Clinic::where('created_at', '>=', $months->first())->get(['created_at'])
            ->countBy(fn (Clinic $clinic): string => $clinic->created_at->format('Y-m'));

        $revenue = SubscriptionPayment::withoutGlobalScopes()
            ->where('status', SubscriptionPayment::STATUS_PAID)
            ->where('paid_at', '>=', $months->first())
            ->get(['amount', 'paid_at'])
            ->groupBy(fn (SubscriptionPayment $payment): string => $payment->paid_at->format('Y-m'))
            ->map(fn ($group) => (float) $group->sum('amount'));

        return [
            'labels' => $months->map(fn (Carbon $month): string => $month->format('M Y'))->all(),
            'clinics' => $months->map(fn (Carbon $month): int => (int) $clinics->get($month->format('Y-m'), 0))->all(),
            'revenue' => $months->map(fn (Carbon $month): float => (float) $revenue->get($month->format('Y-m'), 0))->all(),
        ];
    }
}
