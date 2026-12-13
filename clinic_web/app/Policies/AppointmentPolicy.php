<?php

namespace App\Policies;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\User;

class AppointmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('appointments.view');
    }

    public function view(User $user, Appointment $appointment): bool
    {
        return $user->hasPermission('appointments.view') && $user->inSameClinic($appointment);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('appointments.create');
    }

    public function update(User $user, Appointment $appointment): bool
    {
        return $user->hasPermission('appointments.update') && $user->inSameClinic($appointment);
    }

    public function cancel(User $user, Appointment $appointment): bool
    {
        return $user->hasPermission('appointments.cancel') && $user->inSameClinic($appointment);
    }

    /**
     * Move an appointment through the queue. Cancelling needs the cancel
     * permission; other moves need update rights, or the assigned doctor.
     */
    public function updateStatus(User $user, Appointment $appointment, AppointmentStatus $next): bool
    {
        if (! $user->inSameClinic($appointment)) {
            return false;
        }

        if ($next === AppointmentStatus::Cancelled) {
            return $user->hasPermission('appointments.cancel');
        }

        if ($user->hasPermission('appointments.update')) {
            return true;
        }

        return $user->isDoctor()
            && $appointment->doctor_id === $user->id
            && $user->hasPermission('appointments.view');
    }
}
