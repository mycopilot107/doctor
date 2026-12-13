<?php

namespace App\Http\Controllers\Clinic;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\AmendPrescriptionRequest;
use App\Http\Requests\Clinic\FinalizePrescriptionRequest;
use App\Http\Requests\Clinic\SharePrescriptionRequest;
use App\Http\Requests\Clinic\StorePrescriptionHeaderRequest;
use App\Http\Requests\Clinic\UpdatePrescriptionRequest;
use App\Models\Consultation;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\User;
use App\Services\Prescription\PrescriptionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PrescriptionController extends Controller
{
    public function __construct(private readonly PrescriptionService $prescriptions) {}

    /**
     * Prescription history. Doctors see their own prescriptions; other roles
     * with prescriptions.view can filter by doctor.
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Prescription::class);

        $user = $request->user();
        $search = trim((string) $request->query('q'));
        $status = $request->query('status');
        $from = $request->query('from');
        $to = $request->query('to');

        $prescriptions = Prescription::query()
            ->with(['patient', 'doctor'])
            ->when($user->isDoctor(), fn (Builder $query) => $query->where('doctor_id', $user->id))
            ->when(! $user->isDoctor() && $request->filled('doctor_id'), fn (Builder $query) => $query->where('doctor_id', $request->query('doctor_id')))
            ->when($request->filled('patient_id'), fn (Builder $query) => $query->where('patient_id', $request->query('patient_id')))
            ->when(array_key_exists((string) $status, Prescription::STATUSES), fn (Builder $query) => $query->where('status', $status))
            ->when($from, fn (Builder $query) => $query->whereDateFrom('prescribed_at', $from))
            ->when($to, fn (Builder $query) => $query->whereDateTo('prescribed_at', $to))
            ->when($search !== '', fn (Builder $query) => $query->where(
                'prescription_no',
                'like',
                '%'.addcslashes($search, '%_\\').'%',
            ))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('clinic.prescriptions.index', [
            'prescriptions' => $prescriptions,
            'patients' => Patient::orderBy('name')->limit(500)->get(['id', 'uhid', 'name']),
            'doctors' => $user->isDoctor() ? collect() : $this->doctors(),
            'statuses' => Prescription::STATUSES,
            'filters' => [
                'patient_id' => $request->query('patient_id'),
                'doctor_id' => $request->query('doctor_id'),
                'status' => $status,
                'from' => $from,
                'to' => $to,
                'q' => $search,
            ],
        ]);
    }

    /**
     * Blank prescription form. Nothing is pre-filled with clinical content;
     * ?consultation_id= (or ?patient_id=) only picks the patient.
     */
    public function create(Request $request): View|RedirectResponse
    {
        $this->authorize('create', Prescription::class);

        $consultation = null;

        if ($request->filled('consultation_id')) {
            $consultation = Consultation::with('patient')->findOrFail($request->query('consultation_id'));

            $existing = Prescription::where('consultation_id', $consultation->id)
                ->whereIn('status', [Prescription::STATUS_DRAFT, Prescription::STATUS_FINAL])
                ->latest('id')
                ->first();

            if ($existing !== null) {
                $this->authorize('view', $existing);

                return $existing->isDraft() && $request->user()->can('update', $existing)
                    ? redirect()->route('clinic.prescriptions.edit', $existing)
                    : redirect()->route('clinic.prescriptions.show', $existing);
            }

            $this->authorize('createFor', [Prescription::class, $consultation]);
        }

        return view('clinic.prescriptions.create', [
            'prescription' => new Prescription([
                'patient_id' => $consultation?->patient_id ?? $request->query('patient_id'),
            ]),
            'consultation' => $consultation,
            'patients' => Patient::orderBy('name')->limit(500)->get(['id', 'uhid', 'name', 'mobile']),
            'doctor' => $request->user(),
            'medicineNames' => $this->medicineNames(),
            'foodTimings' => Prescription::foodTimingLabels(),
        ]);
    }

    public function store(StorePrescriptionHeaderRequest $request): RedirectResponse
    {
        $user = $request->user();

        $prescription = $this->prescriptions->create($user, $request->validated());

        if ($request->input('action') === 'finalize') {
            $this->prescriptions->finalize($prescription, $user);

            return redirect()
                ->route('clinic.prescriptions.show', $prescription)
                ->with('status', "Prescription {$prescription->prescription_no} finalized.");
        }

        return redirect()
            ->route('clinic.prescriptions.show', $prescription)
            ->with('status', "Draft prescription {$prescription->prescription_no} saved.");
    }

    public function show(Prescription $prescription): View
    {
        $this->authorize('view', $prescription);

        $prescription->load([
            'items',
            'patient',
            'doctor',
            'doctorProfile',
            'consultation',
            'amendedFrom',
            'amendments',
            'audits.user',
        ]);

        return view('clinic.prescriptions.show', [
            'prescription' => $prescription,
            'foodTimings' => Prescription::foodTimingLabels(),
        ]);
    }

    public function edit(Prescription $prescription): View
    {
        $this->authorize('update', $prescription);

        $prescription->load(['items', 'patient', 'consultation']);

        return view('clinic.prescriptions.edit', [
            'prescription' => $prescription,
            'consultation' => $prescription->consultation,
            'doctor' => $prescription->doctor,
            'medicineNames' => $this->medicineNames(),
            'foodTimings' => Prescription::foodTimingLabels(),
        ]);
    }

    public function update(UpdatePrescriptionRequest $request, Prescription $prescription): RedirectResponse
    {
        $user = $request->user();

        $this->prescriptions->updateDraft($prescription, $user, $request->validated());

        if ($request->input('action') === 'finalize') {
            $this->prescriptions->finalize($prescription, $user);

            return redirect()
                ->route('clinic.prescriptions.show', $prescription)
                ->with('status', "Prescription {$prescription->prescription_no} finalized.");
        }

        return redirect()
            ->route('clinic.prescriptions.show', $prescription)
            ->with('status', 'Draft prescription updated.');
    }

    public function finalize(FinalizePrescriptionRequest $request, Prescription $prescription): RedirectResponse
    {
        $this->prescriptions->finalize($prescription, $request->user());

        return redirect()
            ->route('clinic.prescriptions.show', $prescription)
            ->with('status', "Prescription {$prescription->prescription_no} finalized.");
    }

    /**
     * Amendment form, pre-filled with the doctor's own original entries.
     */
    public function amend(Prescription $prescription): View
    {
        $this->authorize('amend', $prescription);

        $prescription->load(['items', 'patient']);

        return view('clinic.prescriptions.amend', [
            'prescription' => $prescription,
            'medicineNames' => $this->medicineNames(),
            'foodTimings' => Prescription::foodTimingLabels(),
        ]);
    }

    public function storeAmendment(AmendPrescriptionRequest $request, Prescription $prescription): RedirectResponse
    {
        $amendment = $this->prescriptions->amend(
            $prescription,
            $request->user(),
            $request->safe()->except(['amendment_reason', 'doctor_confirms_content']),
            $request->validated('amendment_reason'),
        );

        return redirect()
            ->route('clinic.prescriptions.show', $amendment)
            ->with('status', "Amended prescription {$amendment->prescription_no} issued; {$prescription->prescription_no} is now marked as amended.");
    }

    public function pdf(Request $request, Prescription $prescription): SymfonyResponse
    {
        $this->authorize('downloadPdf', $prescription);

        $this->prescriptions->audit($prescription, $request->user(), 'pdf_downloaded');

        return $this->prescriptions->renderPdf($prescription)
            ->download($this->prescriptions->pdfFileName($prescription));
    }

    public function print(Prescription $prescription): Response
    {
        $this->authorize('downloadPdf', $prescription);

        return response(view('clinic.prescriptions.print', $this->prescriptions->viewData($prescription)));
    }

    public function share(SharePrescriptionRequest $request, Prescription $prescription): RedirectResponse
    {
        $this->prescriptions->share($prescription, $request->user(), $request->validated('email'));

        return back()->with('status', 'Prescription emailed to '.$request->validated('email').'.');
    }

    /**
     * Doctors of the clinic, for the history filter.
     */
    private function doctors()
    {
        return User::query()
            ->where('clinic_id', auth()->user()->clinic_id)
            ->where('role', UserRole::Doctor->value)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Optional catalog names offered as typing suggestions in the medicine
     * field; the doctor still types or confirms every entry.
     *
     * @return list<string>
     */
    private function medicineNames(): array
    {
        return Medicine::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->limit(500)
            ->pluck('name')
            ->all();
    }
}
