<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\StorePatientAllergyRequest;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Services\Patient\PatientService;
use Illuminate\Http\RedirectResponse;

class PatientAllergyController extends Controller
{
    public function __construct(private readonly PatientService $patients) {}

    public function store(StorePatientAllergyRequest $request, Patient $patient): RedirectResponse
    {
        $this->authorize('update', $patient);

        $this->patients->addAllergy($patient, $request->validated());

        return redirect()
            ->route('clinic.patients.show', ['patient' => $patient, 'tab' => 'allergies'])
            ->with('status', 'Allergy added.');
    }

    public function destroy(Patient $patient, PatientAllergy $allergy): RedirectResponse
    {
        $this->authorize('update', $patient);
        abort_unless($allergy->patient_id === $patient->id, 404);

        $this->patients->removeAllergy($allergy);

        return redirect()
            ->route('clinic.patients.show', ['patient' => $patient, 'tab' => 'allergies'])
            ->with('status', 'Allergy removed.');
    }
}
