<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\StoreConsultationRequest;
use App\Http\Requests\Clinic\StorePrescriptionRequest;
use App\Http\Requests\Clinic\UpdateConsultationRequest;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Services\Consultation\ConsultationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ConsultationController extends Controller
{
    public function __construct(private readonly ConsultationService $consultations) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Consultation::class);

        $consultations = Consultation::query()
            ->with(['patient', 'doctor', 'appointment'])
            ->when($request->user()->isDoctor(), fn ($query) => $query->where('doctor_id', $request->user()->id))
            ->latest('id')
            ->paginate(20);

        return view('clinic.consultations.index', ['consultations' => $consultations]);
    }

    /**
     * Start a consultation for an appointment (?appointment_id=).
     */
    public function create(Request $request): View|RedirectResponse
    {
        $appointment = Appointment::with(['patient', 'consultation'])
            ->findOrFail($request->query('appointment_id'));

        $this->authorize('record', [Consultation::class, $appointment]);

        if ($appointment->consultation !== null) {
            return redirect()->route('clinic.consultations.show', $appointment->consultation);
        }

        return view('clinic.consultations.create', [
            'appointment' => $appointment,
            'consultation' => new Consultation,
        ]);
    }

    public function store(StoreConsultationRequest $request): RedirectResponse
    {
        $appointment = Appointment::findOrFail($request->validated('appointment_id'));

        $this->authorize('record', [Consultation::class, $appointment]);

        $consultation = $this->consultations->createForAppointment(
            $appointment,
            $request->user(),
            $request->validated(),
        );

        return redirect()
            ->route('clinic.consultations.show', $consultation)
            ->with('status', 'Consultation recorded.');
    }

    public function show(Consultation $consultation): View
    {
        $this->authorize('view', $consultation);

        $consultation->load(['patient', 'doctor', 'appointment', 'prescriptionItems.prescription', 'prescriptions']);

        return view('clinic.consultations.show', ['consultation' => $consultation]);
    }

    public function edit(Consultation $consultation): View
    {
        $this->authorize('update', $consultation);

        $consultation->load(['patient', 'appointment']);

        return view('clinic.consultations.edit', [
            'consultation' => $consultation,
            'appointment' => $consultation->appointment,
        ]);
    }

    public function update(UpdateConsultationRequest $request, Consultation $consultation): RedirectResponse
    {
        $this->authorize('update', $consultation);

        $this->consultations->update($consultation, $request->validated());

        return redirect()
            ->route('clinic.consultations.show', $consultation)
            ->with('status', 'Consultation updated.');
    }

    public function storePrescription(StorePrescriptionRequest $request, Consultation $consultation): RedirectResponse
    {
        $this->authorize('createFor', [Prescription::class, $consultation]);

        $this->consultations->addPrescription($consultation, $request->validated());

        return back()->with('status', 'Prescription added.');
    }

    public function destroyPrescription(Request $request, PrescriptionItem $prescriptionItem): RedirectResponse
    {
        $this->authorize('delete', $prescriptionItem->prescription);

        $this->consultations->removePrescription($prescriptionItem, $request->user());

        return back()->with('status', 'Prescription medicine removed.');
    }
}
