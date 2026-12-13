<?php

namespace App\Policies;

use App\Models\Doctor;
use App\Models\User;

/**
 * Doctor profiles, schedules and leaves. Clinic owner (or staff.manage) only.
 */
class DoctorPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canManage($user);
    }

    public function view(User $user, Doctor $doctor): bool
    {
        return $this->canManage($user) && $user->inSameClinic($doctor);
    }

    public function create(User $user): bool
    {
        return $this->canManage($user);
    }

    public function update(User $user, Doctor $doctor): bool
    {
        return $this->canManage($user) && $user->inSameClinic($doctor);
    }

    public function deactivate(User $user, Doctor $doctor): bool
    {
        return $this->update($user, $doctor) && $user->id !== $doctor->user_id;
    }

    private function canManage(User $user): bool
    {
        return $user->isClinicOwner() || $user->hasPermission('staff.manage');
    }
}
