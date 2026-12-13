<?php

namespace App\Policies;

use App\Models\Patient;
use App\Models\User;

class PatientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('patients.view');
    }

    public function view(User $user, Patient $patient): bool
    {
        return $user->hasPermission('patients.view') && $user->inSameClinic($patient);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('patients.create');
    }

    public function update(User $user, Patient $patient): bool
    {
        return $user->hasPermission('patients.update') && $user->inSameClinic($patient);
    }

    public function delete(User $user, Patient $patient): bool
    {
        return $user->hasPermission('patients.delete') && $user->inSameClinic($patient);
    }
}
