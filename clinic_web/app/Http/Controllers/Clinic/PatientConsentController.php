<?php

namespace App\Http\Controllers\Clinic;

use App\Enums\ConsentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\StorePatientConsentRequest;
use App\Models\Patient;
use App\Services\Notification\PatientConsentService;
use Illuminate\Http\RedirectResponse;

class PatientConsentController extends Controller
{
    public function __construct(private readonly PatientConsentService $consents) {}

    public function store(StorePatientConsentRequest $request, Patient $patient): RedirectResponse
    {
        $this->authorize('view', $patient);

        $status = ConsentStatus::from($request->validated('status'));

        $this->consents->record(
            $patient,
            $status,
            'clinic_staff',
            $request->user()->id,
            $request->validated('notes'),
        );

        return redirect()
            ->route('clinic.patients.show', ['patient' => $patient, 'tab' => 'messaging'])
            ->with('status', $status === ConsentStatus::OptedIn ? 'WhatsApp opt-in recorded.' : 'WhatsApp opt-out recorded.');
    }
}
