<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\StorePatientRequest;
use App\Http\Requests\Clinic\UpdatePatientRequest;
use App\Http\Resources\Api\V1\PatientDetailResource;
use App\Http\Resources\Api\V1\PatientResource;
use App\Http\Resources\Api\V1\PrescriptionSummaryResource;
use App\Models\Patient;
use App\Models\Prescription;
use App\Services\Patient\PatientService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PatientController extends Controller
{
    private const RECENT_LIMIT = 5;

    public function __construct(private readonly PatientService $patients) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Patient::class);

        return PatientResource::collection(
            $this->patients->search(is_string($request->query('q')) ? $request->query('q') : null, max(1, min((int) $request->query('per_page', 15), 100))),
        );
    }

    public function store(StorePatientRequest $request): JsonResponse
    {
        $this->authorize('create', Patient::class);

        $patient = $this->patients->create($request->validated());

        return (new PatientResource($patient))->response()->setStatusCode(201);
    }

    public function show(Request $request, Patient $patient): PatientDetailResource
    {
        $this->authorize('view', $patient);

        $patient->load([
            'medicalHistories' => fn ($query) => $query->latest('diagnosed_on')->latest('id'),
            'allergies' => fn ($query) => $query->latest('id'),
            'documents' => fn ($query) => $query->latest('id')->limit(50),
        ]);

        $patient->setRelation('recentAppointments', $patient->appointments()
            ->with('doctor')
            ->orderByDesc('appointment_date')
            ->orderByDesc('id')
            ->limit(self::RECENT_LIMIT)
            ->get());

        if ($request->user()->can('viewAny', Prescription::class)) {
            $patient->setRelation('recentPrescriptions', $patient->prescriptions()
                ->with('doctor')
                ->latest('id')
                ->limit(self::RECENT_LIMIT)
                ->get());
        }

        return new PatientDetailResource($patient);
    }

    /**
     * Prescription history of one patient, newest first.
     */
    public function prescriptions(Patient $patient): AnonymousResourceCollection
    {
        $this->authorize('view', $patient);
        $this->authorize('viewAny', Prescription::class);

        return PrescriptionSummaryResource::collection(
            $patient->prescriptions()->with(['doctor', 'patient'])->latest('id')->paginate(20),
        );
    }

    public function update(UpdatePatientRequest $request, Patient $patient): PatientResource
    {
        $this->authorize('update', $patient);

        return new PatientResource($this->patients->update($patient, $request->validated()));
    }

    public function destroy(Patient $patient): JsonResponse
    {
        $this->authorize('delete', $patient);

        $this->patients->delete($patient);

        return response()->json(null, 204);
    }
}
