<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Enums\ClinicStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\AssignPlanRequest;
use App\Http\Requests\SuperAdmin\StoreClinicRequest;
use App\Http\Requests\SuperAdmin\UpdateClinicRequest;
use App\Models\Clinic;
use App\Models\ClinicUser;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Staff;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Subscription\SubscriptionService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ClinicController extends Controller
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $status = $request->query('status');

        $clinics = Clinic::query()
            ->withCount('users')
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(fn ($inner) => $inner
                    ->where('name', 'like', $like)
                    ->orWhere('slug', 'like', $like)
                    ->orWhere('email', 'like', $like));
            })
            ->when(ClinicStatus::tryFrom((string) $status) !== null, fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        // Latest subscription per clinic (bypasses the tenant scope on purpose).
        $latest = Subscription::withoutGlobalScopes()
            ->with('plan')
            ->whereIn('clinic_id', $clinics->pluck('id'))
            ->where('status', '!=', SubscriptionStatus::Pending)
            ->orderBy('id')
            ->get()
            ->keyBy('clinic_id');

        return view('superadmin.clinics.index', [
            'clinics' => $clinics,
            'subscriptions' => $latest,
            'statuses' => ClinicStatus::cases(),
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        return view('superadmin.clinics.create', [
            'clinic' => new Clinic,
            'plans' => Plan::where('is_active', true)->orderBy('price_monthly')->get(),
        ]);
    }

    /**
     * Creates the clinic, its owner login and (optionally) a trial.
     */
    public function store(StoreClinicRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $clinic = DB::transaction(function () use ($data): Clinic {
            $clinic = Clinic::create([
                'name' => $data['name'],
                'slug' => $data['slug'],
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'gstin' => $data['gstin'] ?? null,
                'address' => $data['address'] ?? null,
                'status' => ClinicStatus::Trial,
            ]);

            $owner = User::create([
                'clinic_id' => $clinic->id,
                'name' => $data['owner_name'],
                'email' => $data['owner_email'],
                'mobile' => $data['owner_mobile'] ?? null,
                'password' => $data['owner_password'],
                'role' => UserRole::ClinicOwner,
                'is_active' => true,
            ]);

            $ownerRoleId = Role::where('slug', UserRole::ClinicOwner->value)->value('id');

            if ($ownerRoleId !== null) {
                ClinicUser::withoutGlobalScopes()->create([
                    'clinic_id' => $clinic->id,
                    'user_id' => $owner->id,
                    'role_id' => $ownerRoleId,
                    'is_primary' => true,
                    'is_active' => true,
                    'joined_at' => now(),
                ]);
            }

            Staff::withoutGlobalScopes()->create([
                'clinic_id' => $clinic->id,
                'user_id' => $owner->id,
                'designation' => 'Owner',
                'is_active' => true,
            ]);

            if (! empty($data['plan_id'])) {
                $this->subscriptions->assignPlan(
                    $clinic,
                    Plan::findOrFail($data['plan_id']),
                    SubscriptionStatus::Trial,
                    endsAt: now()->addDays((int) ($data['trial_days'] ?? 14)),
                );
            }

            return $clinic;
        });

        return redirect()
            ->route('superadmin.clinics.index')
            ->with('status', "Clinic \"{$clinic->name}\" created.");
    }

    public function show(Clinic $clinic): View
    {
        $subscription = $this->subscriptions->currentFor($clinic);
        $plan = $subscription?->plan;

        $doctors = User::where('clinic_id', $clinic->id)
            ->where('role', UserRole::Doctor)
            ->with('doctorProfile')
            ->orderBy('name')
            ->get();

        $staff = User::where('clinic_id', $clinic->id)
            ->whereIn('role', [UserRole::ClinicOwner, UserRole::Receptionist, UserRole::ClinicAssistant])
            ->with('staffProfile')
            ->orderBy('name')
            ->get();

        $receptionists = $staff->where('role', UserRole::Receptionist)->count();

        return view('superadmin.clinics.show', [
            'clinic' => $clinic,
            'subscription' => $subscription,
            'history' => Subscription::withoutGlobalScopes()
                ->with('plan')
                ->where('clinic_id', $clinic->id)
                ->latest('id')
                ->limit(10)
                ->get(),
            'plans' => Plan::where('is_active', true)->orderBy('price_monthly')->get(),
            'doctors' => $doctors,
            'staff' => $staff,
            'usage' => [
                'patients' => $clinic->patients()->count(),
                'appointments_month' => $clinic->appointments()
                    ->whereBetween('appointment_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
                    ->count(),
                'invoices_count' => $clinic->invoices()->count(),
                'invoices_total' => (float) $clinic->invoices()->sum('total'),
                'users' => User::where('clinic_id', $clinic->id)->count(),
                'doctors' => $doctors->count(),
                'staff' => $receptionists,
            ],
            'limits' => [
                'users' => $plan?->max_users,
                'doctors' => $plan?->max_doctors,
                'staff' => $plan?->max_staff,
                'patients' => $plan?->max_patients,
            ],
        ]);
    }

    /**
     * Assign or change the clinic's subscription from its detail page.
     */
    public function assignSubscription(AssignPlanRequest $request, Clinic $clinic): RedirectResponse
    {
        $data = $request->validated();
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
            ->route('superadmin.clinics.show', $clinic)
            ->with('status', "{$plan->name} assigned to {$clinic->name}.");
    }

    public function edit(Clinic $clinic): View
    {
        return view('superadmin.clinics.edit', [
            'clinic' => $clinic,
            'subscription' => $this->subscriptions->currentFor($clinic),
        ]);
    }

    public function update(UpdateClinicRequest $request, Clinic $clinic): RedirectResponse
    {
        $clinic->update($request->validated());

        return redirect()
            ->route('superadmin.clinics.index')
            ->with('status', "Clinic \"{$clinic->name}\" updated.");
    }

    public function suspend(Clinic $clinic): RedirectResponse
    {
        $clinic->update(['status' => ClinicStatus::Suspended]);

        return back()->with('status', "Clinic \"{$clinic->name}\" suspended.");
    }

    public function activate(Clinic $clinic): RedirectResponse
    {
        $clinic->update(['status' => ClinicStatus::Active]);

        return back()->with('status', "Clinic \"{$clinic->name}\" activated.");
    }
}
