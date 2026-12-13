<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\UpdateDoctorScheduleRequest;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Services\Doctor\DoctorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DoctorScheduleController extends Controller
{
    public function __construct(private readonly DoctorService $doctors) {}

    public function edit(Doctor $doctor): View
    {
        $this->authorize('update', $doctor);

        return view('clinic.doctors.schedule', [
            'doctor' => $doctor->load('user'),
            'weekdays' => DoctorSchedule::WEEKDAYS,
            'schedules' => $doctor->schedules()->orderBy('start_time')->get()->keyBy('weekday'),
        ]);
    }

    public function update(UpdateDoctorScheduleRequest $request, Doctor $doctor): RedirectResponse
    {
        $this->authorize('update', $doctor);

        $this->doctors->syncSchedules($doctor, $request->days());

        return redirect()
            ->route('clinic.doctors.show', $doctor)
            ->with('status', 'Weekly schedule saved.');
    }
}
