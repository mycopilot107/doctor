<?php

namespace App\Http\Controllers\Clinic;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\StoreStaffRequest;
use App\Http\Requests\Clinic\UpdateStaffRequest;
use App\Models\User;
use App\Services\Staff\StaffService;
use App\Services\Subscription\PlanAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function __construct(
        private readonly StaffService $staff,
        private readonly PlanAccessService $plans,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', User::class);

        return view('clinic.staff.index', [
            'members' => $this->staff->paginate($request->query('role')),
            'roleOptions' => StaffService::LISTED_ROLES,
            'role' => $request->query('role'),
            'planUsage' => $this->plans->summary($request->user()->clinic)['limits']['staff'],
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', User::class);

        return view('clinic.staff.create', [
            'member' => new User(['is_active' => true]),
            'roles' => StaffService::FRONT_DESK_ROLES,
        ]);
    }

    public function store(StoreStaffRequest $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        $member = $this->staff->create($request->validated());

        return redirect()
            ->route('clinic.staff.index')
            ->with('status', "{$member->name} added as {$member->role->label()}.");
    }

    public function edit(string $staff): View
    {
        $member = $this->staff->find($staff);
        $this->authorize('update', $member);

        return view('clinic.staff.edit', [
            'member' => $member,
            // Doctors are managed from the Doctors menu; their role is fixed.
            'roles' => $member->isDoctor() ? [UserRole::Doctor] : StaffService::FRONT_DESK_ROLES,
            'permissions' => $this->staff->permissionsFor($member),
        ]);
    }

    public function update(UpdateStaffRequest $request, string $staff): RedirectResponse
    {
        $member = $this->staff->find($staff);
        $this->authorize('update', $member);

        $this->staff->update($member, $request->validated());

        return redirect()
            ->route('clinic.staff.index')
            ->with('status', "{$member->name} updated.");
    }

    public function deactivate(string $staff): RedirectResponse
    {
        $member = $this->staff->find($staff);
        $this->authorize('deactivate', $member);

        $this->staff->setActive($member, false);

        return back()->with('status', "{$member->name} deactivated.");
    }

    public function activate(string $staff): RedirectResponse
    {
        $member = $this->staff->find($staff);
        $this->authorize('update', $member);

        $this->staff->setActive($member, true);

        return back()->with('status', "{$member->name} activated.");
    }
}
