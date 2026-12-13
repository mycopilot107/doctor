<?php

namespace App\Policies;

use App\Models\Consultation;
use App\Models\Prescription;
use App\Models\User;

/**
 * Anyone with prescriptions.view can read, download and share finalized
 * prescriptions within their clinic. Only the treating doctor writes: drafts
 * can be edited and finalized, finalized prescriptions can only be amended.
 */
class PrescriptionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('prescriptions.view');
    }

    public function view(User $user, Prescription $prescription): bool
    {
        return $user->hasPermission('prescriptions.view') && $user->inSameClinic($prescription);
    }

    /**
     * Write a new prescription (doctors only).
     */
    public function create(User $user): bool
    {
        return $user->isDoctor() && $user->hasPermission('prescriptions.create');
    }

    /**
     * Add a prescription line to a consultation (doctor who owns it, while
     * the consultation's prescription is not finalized).
     */
    public function createFor(User $user, Consultation $consultation): bool
    {
        return $this->create($user)
            && $user->inSameClinic($consultation)
            && $consultation->doctor_id === $user->id
            && ! Prescription::where('consultation_id', $consultation->id)
                ->where('status', Prescription::STATUS_FINAL)
                ->exists();
    }

    /**
     * Edit a draft (owning doctor only).
     */
    public function update(User $user, Prescription $prescription): bool
    {
        return $this->isTreatingDoctor($user, $prescription) && $prescription->isDraft();
    }

    public function finalize(User $user, Prescription $prescription): bool
    {
        return $this->isTreatingDoctor($user, $prescription) && $prescription->isDraft();
    }

    public function amend(User $user, Prescription $prescription): bool
    {
        return $prescription->canAmend($user);
    }

    /**
     * Remove a medicine line (drafts only).
     */
    public function delete(User $user, Prescription $prescription): bool
    {
        return $this->update($user, $prescription);
    }

    public function downloadPdf(User $user, Prescription $prescription): bool
    {
        return $this->view($user, $prescription);
    }

    /**
     * Email to a patient or authorized recipient; only finalized prescriptions.
     */
    public function share(User $user, Prescription $prescription): bool
    {
        return $this->view($user, $prescription) && $prescription->isFinal();
    }

    private function isTreatingDoctor(User $user, Prescription $prescription): bool
    {
        return $user->isDoctor()
            && $user->hasPermission('prescriptions.create')
            && $user->inSameClinic($prescription)
            && (int) $prescription->doctor_id === (int) $user->id;
    }
}
