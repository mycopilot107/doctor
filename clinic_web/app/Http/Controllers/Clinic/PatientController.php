<?php

namespace App\Http\Controllers\Clinic;

use App\Enums\ConsentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\StorePatientRequest;
use App\Http\Requests\Clinic\UpdatePatientRequest;
use App\Models\Patient;
use App\Services\Notification\PatientConsentService;
use App\Services\Patient\PatientService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

class PatientController extends Controller
{
    public function __construct(
        private readonly PatientService $patients,
        private readonly PatientConsentService $consents,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Patient::class);

        $filters = [
            'q' => trim((string) $request->query('q')),
            'gender' => $request->query('gender'),
            'from' => $request->query('from'),
            'to' => $request->query('to'),
        ];

        return view('clinic.patients.index', [
            'patients' => $this->patients->filter($filters),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Patient::class);

        return view('clinic.patients.create', ['patient' => new Patient]);
    }

    public function store(StorePatientRequest $request): RedirectResponse
    {
        $this->authorize('create', Patient::class);

        $patient = $this->patients->create(Arr::except($request->validated(), ['whatsapp_consent']));

        // The checkbox records that the patient agreed to WhatsApp messages
        // at the front desk; it is never assumed.
        if ($request->boolean('whatsapp_consent') && $request->user()->hasPermission('consent.manage')) {
            $this->consents->record($patient, ConsentStatus::OptedIn, 'registration', $request->user()->id);
        }

        return redirect()
            ->route('clinic.patients.show', $patient)
            ->with('status', "Patient registered with UHID {$patient->uhid}.");
    }

    public function show(Request $request, Patient $patient): View
    {
        $this->authorize('view', $patient);

        $user = $request->user();

        return view('clinic.patients.show', [
            'patient' => $patient,
            'tab' => $request->query('tab', 'overview'),
            'histories' => $patient->medicalHistories()->latest('diagnosed_on')->latest('id')->get(),
            'allergies' => $patient->allergies()->latest('id')->get(),
            'documents' => $patient->documents()->with('uploader')->latest('id')->limit(50)->get(),
            'appointments' => $user->hasPermission('appointments.view')
                ? $patient->appointments()->with(['doctor', 'consultation'])->latest('appointment_date')->latest('id')->limit(20)->get()
                : collect(),
            'consents' => $user->hasPermission('consent.view')
                ? $patient->notificationConsents()->with('recorder')->latest('recorded_at')->latest('id')->limit(20)->get()
                : collect(),
            'invoices' => $user->hasPermission('billing.view')
                ? $patient->invoices()->latest('id')->limit(20)->get()
                : collect(),
        ]);
    }

    public function edit(Patient $patient): View
    {
        $this->authorize('update', $patient);

        return view('clinic.patients.edit', ['patient' => $patient]);
    }

    public function update(UpdatePatientRequest $request, Patient $patient): RedirectResponse
    {
        $this->authorize('update', $patient);

        $this->patients->update($patient, Arr::except($request->validated(), ['whatsapp_consent']));

        return redirect()
            ->route('clinic.patients.show', $patient)
            ->with('status', 'Patient updated.');
    }

    public function destroy(Patient $patient): RedirectResponse
    {
        $this->authorize('delete', $patient);

        $this->patients->delete($patient);

        return redirect()
            ->route('clinic.patients.index')
            ->with('status', 'Patient removed.');
    }
}
