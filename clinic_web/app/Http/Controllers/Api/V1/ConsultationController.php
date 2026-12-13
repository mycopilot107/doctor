<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\StoreConsultationRequest;
use App\Http\Requests\Clinic\StorePrescriptionRequest;
use App\Http\Requests\Clinic\UpdateConsultationRequest;
use App\Http\Resources\Api\V1\ConsultationResource;
use App\Http\Resources\Api\V1\PrescriptionResource;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Services\Consultation\ConsultationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ConsultationController extends Controller
{
    public function __construct(private readonly ConsultationService $consultations) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Consultation::class);

        $consultations = Consultation::query()
            ->with(['patient', 'doctor'])
            ->when($request->filled('patient_id'), fn ($query) => $query->where('patient_id', $request->query('patient_id')))
            ->when($request->user()->isDoctor(), fn ($query) => $query->where('doctor_id', $request->user()->id))
            ->latest('id')
            ->paginate(max(1, min((int) $request->query('per_page', 20), 100)));

        return ConsultationResource::collection($consultations);
    }

    public function store(StoreConsultationRequest $request): JsonResponse
    {
        $appointment = Appointment::findOrFail($request->validated('appointment_id'));

        $this->authorize('record', [Consultation::class, $appointment]);

        $consultation = $this->consultations->createForAppointment(
            $appointment,
            $request->user(),
            $request->validated(),
        );

        return (new ConsultationResource($consultation->load(['patient', 'doctor'])))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Consultation $consultation): ConsultationResource
    {
        $this->authorize('view', $consultation);

        return new ConsultationResource($consultation->load(['patient', 'doctor', 'prescriptionItems']));
    }

    public function update(UpdateConsultationRequest $request, Consultation $consultation): ConsultationResource
    {
        $this->authorize('update', $consultation);

        $consultation = $this->consultations->update($consultation, $request->validated());

        return new ConsultationResource($consultation->load(['patient', 'doctor']));
    }

    public function storePrescription(StorePrescriptionRequest $request, Consultation $consultation): JsonResponse
    {
        $this->authorize('createFor', [Prescription::class, $consultation]);

        $prescription = $this->consultations->addPrescription($consultation, $request->validated());

        return (new PrescriptionResource($prescription))->response()->setStatusCode(201);
    }

    public function destroyPrescription(Request $request, PrescriptionItem $prescription): JsonResponse
    {
        $this->authorize('delete', $prescription->prescription);

        $this->consultations->removePrescription($prescription, $request->user());

        return response()->json(null, 204);
    }
}
