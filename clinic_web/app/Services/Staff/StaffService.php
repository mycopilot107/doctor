<?php

namespace App\Services\Staff;

use App\Enums\UserRole;
use App\Exceptions\PlanRestrictedException;
use App\Models\Doctor;
use App\Models\Permission;
use App\Models\Staff;
use App\Models\User;
use App\Services\Doctor\DoctorService;
use App\Services\Subscription\PlanAccessService;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StaffService
{
    /**
     * Roles that appear in the staff list. Doctors keep a login here, but
     * are created and managed from the Doctors menu.
     *
     * @var array<int, UserRole>
     */
    public const LISTED_ROLES = [UserRole::Doctor, UserRole::Receptionist, UserRole::ClinicAssistant];

    /**
     * Roles that can be created from the staff form.
     *
     * @var array<int, UserRole>
     */
    public const FRONT_DESK_ROLES = [UserRole::Receptionist, UserRole::ClinicAssistant];

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly ClinicMembershipService $memberships,
        private readonly DoctorService $doctors,
        private readonly PlanAccessService $plans,
    ) {}

    /**
     * Doctors, receptionists and clinic assistants of the current clinic.
     */
    public function query(): Builder
    {
        return User::query()
            ->where('clinic_id', $this->clinicId())
            ->whereIn('role', array_map(fn (UserRole $role): string => $role->value, self::LISTED_ROLES));
    }

    public function paginate(?string $role = null, int $perPage = 15): LengthAwarePaginator
    {
        return $this->query()
            ->when($role !== null && $role !== '', fn (Builder $query) => $query->where('role', $role))
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @throws ModelNotFoundException
     */
    public function find(int|string $id): User
    {
        return $this->query()->findOrFail($id);
    }

    /**
     * Create the login, the clinic membership and the staff (or doctor) profile.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): User
    {
        return DB::transaction(function () use ($data): User {
            if ($data['is_active'] ?? true) {
                $this->plans->assertCanAddMember($this->clinicId(), UserRole::from($data['role']));
            }

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'mobile' => $data['mobile'] ?? null,
                'password' => $data['password'],
                'role' => UserRole::from($data['role']),
                'clinic_id' => $this->clinicId(),
                'is_active' => $data['is_active'] ?? true,
            ]);

            if ($user->isDoctor()) {
                $this->doctors->createProfile($user);
            } else {
                $this->memberships->sync($user);
                $this->syncProfile($user);
            }

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $staff, array $data): User
    {
        $attributes = collect($data)
            ->only(['name', 'email', 'mobile', 'is_active'])
            ->all();

        if (isset($data['role'])) {
            $attributes['role'] = UserRole::from($data['role']);
        }

        if (! empty($data['password'])) {
            $attributes['password'] = $data['password'];
        }

        DB::transaction(function () use ($staff, $attributes): void {
            $this->assertSeatAvailable($staff, $attributes['role'] ?? $staff->role, (bool) ($attributes['is_active'] ?? $staff->is_active));

            $staff->update($attributes);
            $this->memberships->sync($staff);
            $this->syncProfile($staff);
        });

        if (array_key_exists('is_active', $attributes) && ! $attributes['is_active']) {
            $staff->tokens()->delete();
        }

        return $staff->refresh();
    }

    public function setActive(User $staff, bool $active): User
    {
        DB::transaction(function () use ($staff, $active): void {
            $this->assertSeatAvailable($staff, $staff->role, $active);

            $staff->update(['is_active' => $active]);
            $this->memberships->sync($staff);
            $this->syncProfile($staff);
        });

        if (! $active) {
            // Revoke API tokens so deactivation takes effect immediately.
            $staff->tokens()->delete();
        }

        return $staff;
    }

    /**
     * Permissions granted by the user's role (read-only), grouped by area.
     *
     * @return Collection<string, Collection<int, Permission>>
     */
    public function permissionsFor(User|UserRole $subject): Collection
    {
        $role = $subject instanceof User ? $subject->role : $subject;

        return Permission::query()
            ->join('role_permissions', 'role_permissions.permission_id', '=', 'permissions.id')
            ->join('roles', 'roles.id', '=', 'role_permissions.role_id')
            ->where('roles.slug', $role->value)
            ->orderBy('permissions.group')
            ->orderBy('permissions.name')
            ->get(['permissions.*'])
            ->groupBy('group');
    }

    /**
     * A user taking a seat (being re-activated, or moving to a role with its
     * own limit) must fit the plan.
     *
     * @throws PlanRestrictedException
     */
    private function assertSeatAvailable(User $user, UserRole $newRole, bool $willBeActive): void
    {
        if (! $willBeActive) {
            return;
        }

        $reactivated = ! $user->is_active;

        if ($reactivated || $newRole !== $user->role) {
            $this->plans->assertCanAddMember($this->clinicId(), $newRole, isNewSeat: $reactivated);
        }
    }

    /**
     * Keep the Staff / Doctor profile rows aligned with the login.
     */
    private function syncProfile(User $user): void
    {
        $clinicId = $this->clinicId();

        if ($user->isDoctor()) {
            Doctor::query()
                ->where('user_id', $user->id)
                ->update(['is_active' => $user->is_active]);

            return;
        }

        $profile = Staff::withTrashed()->firstOrNew([
            'clinic_id' => $clinicId,
            'user_id' => $user->id,
        ]);

        if ($profile->trashed()) {
            $profile->restore();
        }

        $profile->fill([
            'designation' => $user->role->label(),
            'joined_on' => $profile->joined_on ?? today(),
            'is_active' => $user->is_active,
        ])->save();
    }

    private function clinicId(): int
    {
        return $this->tenant->id() ?? throw new RuntimeException('No clinic in the current context.');
    }
}
