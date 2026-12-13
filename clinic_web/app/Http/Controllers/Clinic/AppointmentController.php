<?php

namespace App\Http\Controllers\Clinic;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\StoreAppointmentRequest;
use App\Http\Requests\Clinic\UpdateAppointmentRequest;
use App\Http\Requests\Clinic\UpdateAppointmentStatusRequest;
use App\Models\Appointment;
use App\Models\Patient;
use App\Services\Appointment\AppointmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class AppointmentController extends Controller
{
    public function __construct(private readonly AppointmentService $appointments) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Appointment::class);

        $user = $request->user();
        $date = $request->query('date', today()->toDateString());

        $filters = [
            'date' => $date,
            'q' => trim((string) $request->query('q')),
            'status' => $request->query('status'),
            // Doctors only see their own queue.
            'doctor_id' => $user->isDoctor() ? $user->id : $request->query('doctor_id'),
        ];

        return view('clinic.appointments.index', [
            'appointments' => $this->appointments->query($filters)->paginate(25)->withQueryString(),
            'doctors' => $this->appointments->activeDoctors(),
            'statuses' => AppointmentStatus::cases(),
            'filters' => $filters,
            'day' => Carbon::parse($date),
        ]);
    }

    /**
     * Month grid (default) or week list of appointments by date.
     */
    public function calendar(Request $request): View
    {
        $this->authorize('viewAny', Appointment::class);

        $request->validate([
            'view' => ['nullable', 'in:month,week'],
            'date' => ['nullable', 'date'],
        ]);

        $user = $request->user();
        $doctorId = $user->isDoctor() ? $user->id : $request->query('doctor_id');
        $view = $request->query('view', 'month');
        $focus = Carbon::parse($request->query('date', today()->toDateString()));

        if ($view === 'week') {
            $from = $focus->copy()->startOfWeek(Carbon::MONDAY);
            $to = $from->copy()->endOfWeek(Carbon::SUNDAY);
        } else {
            $from = $focus->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY);
            $to = $focus->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
        }

        return view('clinic.appointments.calendar', [
            'view' => $view,
            'focus' => $focus,
            'from' => $from,
            'to' => $to,
            'counts' => $this->appointments->dailyCounts($from, $to, $doctorId),
            'byDate' => $view === 'week' ? $this->appointments->betweenDates($from, $to, $doctorId) : collect(),
            'selectedDay' => $this->appointments->query(['date' => $focus->toDateString(), 'doctor_id' => $doctorId])->get(),
            'doctors' => $this->appointments->activeDoctors(),
            'doctorId' => $doctorId,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Appointment::class);

        return view('clinic.appointments.create', [
            'appointment' => new Appointment([
                'patient_id' => $request->query('patient_id'),
                'appointment_date' => today(),
            ]),
            'patients' => Patient::orderBy('name')->limit(500)->get(['id', 'uhid', 'name', 'mobile']),
            'doctors' => $this->appointments->activeDoctors(),
        ]);
    }

    public function store(StoreAppointmentRequest $request): RedirectResponse
    {
        $this->authorize('create', Appointment::class);

        $appointment = $this->appointments->create($request->validated());

        return redirect()
            ->route('clinic.appointments.show', $appointment)
            ->with('status', "Appointment booked. Token #{$appointment->token_number} issued"
                .($appointment->visit_type === 'walk_in' ? ' (walk-in, checked in).' : '.'));
    }

    public function show(Appointment $appointment): View
    {
        $this->authorize('view', $appointment);

        $appointment->load(['patient', 'doctor', 'consultation', 'token']);

        return view('clinic.appointments.show', ['appointment' => $appointment]);
    }

    public function edit(Appointment $appointment): View
    {
        $this->authorize('update', $appointment);

        return view('clinic.appointments.edit', [
            'appointment' => $appointment,
            'patients' => Patient::orderBy('name')->limit(500)->get(['id', 'uhid', 'name', 'mobile']),
            'doctors' => $this->appointments->activeDoctors(),
        ]);
    }

    public function update(UpdateAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('update', $appointment);

        $this->appointments->update($appointment, $request->validated());

        return redirect()
            ->route('clinic.appointments.show', $appointment)
            ->with('status', 'Appointment updated.');
    }

    public function status(UpdateAppointmentStatusRequest $request, Appointment $appointment): RedirectResponse
    {
        $next = $request->status();

        $this->authorize('updateStatus', [$appointment, $next]);

        $this->appointments->transition($appointment, $next, $request->validated('note'));

        return back()->with('status', "Appointment marked {$next->label()}.");
    }
}
