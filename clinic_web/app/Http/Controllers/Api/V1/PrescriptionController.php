<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\FinalizePrescriptionRequest;
use App\Http\Requests\Api\V1\StorePrescriptionRequest;
use App\Http\Requests\Api\V1\UpdatePrescriptionRequest;
use App\Http\Resources\Api\V1\PrescriptionDetailResource;
use App\Http\Resources\Api\V1\PrescriptionSummaryResource;
use App\Models\Prescription;
use App\Services\Prescription\PrescriptionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class PrescriptionController extends Controller
{
    public function __construct(private readonly PrescriptionService $prescriptions) {}

    /**
     * Doctors see their own prescriptions; other roles with
     * prescriptions.view can filter by doctor_id.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Prescription::class);

        $user = $request->user();
        $status = $request->query('status');
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';

        $query = Prescription::query()
            ->with(['patient', 'doctor'])
            ->when($user->isDoctor(), fn (Builder $builder) => $builder->where('doctor_id', $user->id))
            ->when(! $user->isDoctor() && $request->filled('doctor_id'), fn (Builder $builder) => $builder->where('doctor_id', $request->query('doctor_id')))
            ->when($request->filled('patient_id'), fn (Builder $builder) => $builder->where('patient_id', $request->query('patient_id')))
            ->when(is_string($status) && array_key_exists($status, Prescription::STATUSES), fn (Builder $builder) => $builder->where('status', $status))
            ->when($request->filled('date'), fn (Builder $builder) => $builder->whereOnDate('prescribed_at', $request->query('date')))
            ->when($search !== '', function (Builder $builder) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $builder->where(function (Builder $inner) use ($like): void {
                    $inner->where('prescription_no', 'like', $like)
                        ->orWhereHas('patient', fn (Builder $patient) => $patient
                            ->where('name', 'like', $like)
                            ->orWhere('mobile', 'like', $like)
                            ->orWhere('uhid', 'like', $like));
                });
            })
            ->latest('id');

        return PrescriptionSummaryResource::collection(
            $query->paginate(max(1, min((int) $request->query('per_page', 20), 100))),
        );
    }

    public function store(StorePrescriptionRequest $request): JsonResponse
    {
        $user = $request->user();

        $prescription = $this->prescriptions->create($user, $request->validated());

        if ($request->input('action') === 'finalize') {
            $prescription = $this->prescriptions->finalize($prescription, $user);
        }

        return (new PrescriptionDetailResource($this->loadDetail($prescription)))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Prescription $prescription): PrescriptionDetailResource
    {
        $this->authorize('view', $prescription);

        return new PrescriptionDetailResource($this->loadDetail($prescription));
    }

    public function update(UpdatePrescriptionRequest $request, Prescription $prescription): PrescriptionDetailResource
    {
        $user = $request->user();

        $prescription = $this->prescriptions->updateDraft($prescription, $user, $request->validated());

        if ($request->input('action') === 'finalize') {
            $prescription = $this->prescriptions->finalize($prescription, $user);
        }

        return new PrescriptionDetailResource($this->loadDetail($prescription));
    }

    public function finalize(FinalizePrescriptionRequest $request, Prescription $prescription): PrescriptionDetailResource
    {
        $prescription = $this->prescriptions->finalize($prescription, $request->user());

        return new PrescriptionDetailResource($this->loadDetail($prescription));
    }

    public function pdf(Request $request, Prescription $prescription): Response
    {
        $this->authorize('downloadPdf', $prescription);

        $this->prescriptions->audit($prescription, $request->user(), 'pdf_downloaded');

        return $this->prescriptions->renderPdf($prescription)
            ->download($this->prescriptions->pdfFileName($prescription));
    }

    private function loadDetail(Prescription $prescription): Prescription
    {
        return $prescription->load(['items', 'patient', 'doctor']);
    }
}
