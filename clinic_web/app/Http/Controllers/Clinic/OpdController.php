<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Services\Appointment\AppointmentService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OpdController extends Controller
{
    public function __construct(private readonly AppointmentService $appointments) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Appointment::class);

        $user = $request->user();
        $date = $request->validate(['date' => ['nullable', 'date']])['date'] ?? today()->toDateString();

        // Doctors only see their own queue.
        $doctorId = $user->isDoctor() ? $user->id : $request->query('doctor_id');

        return view('clinic.opd.index', [
            'board' => $this->appointments->opdBoard($date, $doctorId),
            'doctors' => $this->appointments->activeDoctors(),
            'date' => $date,
            'doctorId' => $doctorId,
        ]);
    }
}
