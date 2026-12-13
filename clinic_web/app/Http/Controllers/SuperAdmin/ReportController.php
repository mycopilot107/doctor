<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Enums\ClinicStatus;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(): View
    {
        $paid = SubscriptionPayment::withoutGlobalScopes()->where('status', SubscriptionPayment::STATUS_PAID);

        $revenueByMonth = (clone $paid)
            ->whereNotNull('paid_at')
            ->get(['amount', 'paid_at'])
            ->groupBy(fn (SubscriptionPayment $payment): string => $payment->paid_at->format('Y-m'))
            ->map(fn ($group): array => [
                'month' => $group->first()->paid_at->format('M Y'),
                'count' => $group->count(),
                'total' => (float) $group->sum('amount'),
            ])
            ->sortKeysDesc()
            ->take(12);

        return view('superadmin.reports.index', [
            'summary' => [
                'total_clinics' => Clinic::count(),
                'active_subscriptions' => Subscription::withoutGlobalScopes()
                    ->where('status', SubscriptionStatus::Active->value)->count(),
                'active_plans' => Plan::where('is_active', true)->count(),
                'total_revenue' => (float) (clone $paid)->sum('amount'),
                'refunded' => (float) SubscriptionPayment::withoutGlobalScopes()
                    ->where('status', SubscriptionPayment::STATUS_REFUNDED)->sum('amount'),
            ],
            'clinicsByStatus' => collect(ClinicStatus::cases())->map(fn (ClinicStatus $status): array => [
                'status' => $status,
                'count' => Clinic::where('status', $status)->count(),
            ]),
            'revenueByMonth' => $revenueByMonth,
        ]);
    }
}
