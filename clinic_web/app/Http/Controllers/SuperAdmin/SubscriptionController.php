<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\AssignPlanRequest;
use App\Http\Requests\SuperAdmin\RenewSubscriptionRequest;
use App\Models\Clinic;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Subscription\SubscriptionService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $clinicId = $request->query('clinic_id');
        $planId = $request->query('plan_id');
        $search = trim((string) $request->query('q'));

        $subscriptions = Subscription::withoutGlobalScopes()
            ->with(['clinic', 'plan'])
            ->when(SubscriptionStatus::tryFrom((string) $status) !== null, fn ($query) => $query->where('status', $status))
            ->when(filled($clinicId), fn ($query) => $query->where('clinic_id', $clinicId))
            ->when(filled($planId), fn ($query) => $query->where('plan_id', $planId))
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->whereHas('clinic', fn ($clinic) => $clinic->where('name', 'like', $like));
            })
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('superadmin.subscriptions.index', [
            'subscriptions' => $subscriptions,
            'statuses' => SubscriptionStatus::cases(),
            'status' => $status,
            'filters' => compact('clinicId', 'planId', 'search'),
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'plans' => Plan::where('is_active', true)->orderBy('price_monthly')->get(),
        ]);
    }

    /**
     * Manually assign a plan (demo / offline payments, no Razorpay needed).
     */
    public function store(AssignPlanRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $clinic = Clinic::findOrFail($data['clinic_id']);
        $plan = Plan::findOrFail($data['plan_id']);

        $this->subscriptions->assignManually(
            $clinic,
            $plan,
            SubscriptionStatus::from($data['status']),
            ! empty($data['ends_at']) ? Carbon::parse($data['ends_at']) : null,
            (bool) ($data['record_payment'] ?? false),
            $request->user()->id,
        );

        return redirect()
            ->route('superadmin.subscriptions.index')
            ->with('status', "{$plan->name} assigned to {$clinic->name}.");
    }

    public function renew(RenewSubscriptionRequest $request, int $subscription): RedirectResponse
    {
        $record = $this->find($subscription);
        $cycle = $request->validated('cycle');

        $this->subscriptions->renew($record, $cycle);

        return back()->with('status', 'Subscription renewed for one '.($cycle === 'yearly' ? 'year' : 'month').'.');
    }

    public function cancel(int $subscription): RedirectResponse
    {
        $this->subscriptions->cancel($this->find($subscription));

        return back()->with('status', 'Subscription cancelled. Access continues until the end date.');
    }

    public function expire(int $subscription): RedirectResponse
    {
        $this->subscriptions->expire($this->find($subscription));

        return back()->with('status', 'Subscription expired.');
    }

    private function find(int $id): Subscription
    {
        return Subscription::withoutGlobalScopes()->findOrFail($id);
    }
}
