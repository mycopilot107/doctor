<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateAppointmentStatusRequest;
use App\Http\Requests\Clinic\StoreAppointmentRequest;
use App\Http\Requests\Clinic\UpdateAppointmentRequest;
use App\Http\Resources\Api\V1\AppointmentResource;
use App\Models\Appointment;
use App\Services\Appointment\AppointmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AppointmentController extends Controller
{
    public function __construct(private readonly AppointmentService $appointments) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Appointment::class);

        $user = $request->user();

        $filters = [
            'date' => $request->query('date'),
            'status' => $request->query('status'),
            'patient_id' => $request->query('patient_id'),
            // Doctors only see their own queue.
            'doctor_id' => $user->isDoctor() ? $user->id : $request->query('doctor_id'),
        ];

        return AppointmentResource::collection(
            $this->appointments->query($filters)->paginate(max(1, min((int) $request->query('per_page', 25), 100))),
        );
    }

    public function store(StoreAppointmentRequest $request): JsonResponse
    {
        $this->authorize('create', Appointment::class);

        $appointment = $this->appointments->create($request->validated())->load(['patient', 'doctor']);

        return (new AppointmentResource($appointment))->response()->setStatusCode(201);
    }

    public function show(Request $request, Appointment $appointment): AppointmentResource
    {
        $this->authorize('view', $appointment);

        $appointment->load(['patient', 'doctor', 'consultation']);

        // Clinical notes are only for roles that may read consultations.
        if ($appointment->consultation !== null && $request->user()->cannot('view', $appointment->consultation)) {
            $appointment->unsetRelation('consultation');
        }

        return new AppointmentResource($appointment);
    }

    public function update(UpdateAppointmentRequest $request, Appointment $appointment): AppointmentResource
    {
        $this->authorize('update', $appointment);

        $appointment = $this->appointments->update($appointment, $request->validated());

        return new AppointmentResource($appointment->load(['patient', 'doctor']));
    }

    public function status(UpdateAppointmentStatusRequest $request, Appointment $appointment): AppointmentResource
    {
        $next = $request->status();

        $this->authorize('updateStatus', [$appointment, $next]);

        $appointment = $this->appointments->transition($appointment, $next, $request->validated('note'));

        return new AppointmentResource($appointment->load(['patient', 'doctor']));
    }
}
