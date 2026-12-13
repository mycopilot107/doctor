<?php

namespace App\Policies;

use App\Models\User;
use App\Services\Staff\StaffService;

/**
 * Staff (doctors, receptionists & clinic assistants) management. Clinic owner only.
 * Registered for the User model; $staff is the member being acted on.
 */
class StaffPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isClinicOwner();
    }

    public function view(User $user, User $staff): bool
    {
        return $this->manages($user, $staff);
    }

    public function create(User $user): bool
    {
        return $user->isClinicOwner();
    }

    public function update(User $user, User $staff): bool
    {
        return $this->manages($user, $staff);
    }

    public function deactivate(User $user, User $staff): bool
    {
        return $this->manages($user, $staff) && $user->id !== $staff->id;
    }

    private function manages(User $user, User $staff): bool
    {
        return $user->isClinicOwner()
            && $user->inSameClinic($staff)
            && in_array($staff->role, StaffService::LISTED_ROLES, true);
    }
}
