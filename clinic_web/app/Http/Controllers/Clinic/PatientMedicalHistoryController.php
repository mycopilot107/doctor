<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\StorePatientMedicalHistoryRequest;
use App\Models\Patient;
use App\Models\PatientMedicalHistory;
use App\Services\Patient\PatientService;
use Illuminate\Http\RedirectResponse;

class PatientMedicalHistoryController extends Controller
{
    public function __construct(private readonly PatientService $patients) {}

    public function store(StorePatientMedicalHistoryRequest $request, Patient $patient): RedirectResponse
    {
        $this->authorize('update', $patient);

        $this->patients->addMedicalHistory($patient, $request->validated(), $request->user()->id);

        return redirect()
            ->route('clinic.patients.show', ['patient' => $patient, 'tab' => 'history'])
            ->with('status', 'Medical history added.');
    }

    public function destroy(Patient $patient, PatientMedicalHistory $history): RedirectResponse
    {
        $this->authorize('update', $patient);
        abort_unless($history->patient_id === $patient->id, 404);

        $this->patients->removeMedicalHistory($history);

        return redirect()
            ->route('clinic.patients.show', ['patient' => $patient, 'tab' => 'history'])
            ->with('status', 'Medical history removed.');
    }
}
