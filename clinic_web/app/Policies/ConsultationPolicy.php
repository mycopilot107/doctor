<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\User;

/**
 * Anyone with consultations.view can read; only doctors can write, and only
 * for their own appointments / consultations.
 */
class ConsultationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('consultations.view');
    }

    public function view(User $user, Consultation $consultation): bool
    {
        return $user->hasPermission('consultations.view') && $user->inSameClinic($consultation);
    }

    public function create(User $user): bool
    {
        return $user->isDoctor() && $user->hasPermission('consultations.create');
    }

    /**
     * Whether the doctor may record a consultation for this appointment.
     */
    public function record(User $user, Appointment $appointment): bool
    {
        return $this->create($user)
            && $user->inSameClinic($appointment)
            && $appointment->doctor_id === $user->id;
    }

    public function update(User $user, Consultation $consultation): bool
    {
        return $user->isDoctor()
            && $user->hasPermission('consultations.update')
            && $user->inSameClinic($consultation)
            && $consultation->doctor_id === $user->id;
    }
}
