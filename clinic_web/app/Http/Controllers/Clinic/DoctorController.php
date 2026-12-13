<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\StoreDoctorRequest;
use App\Http\Requests\Clinic\UpdateDoctorRequest;
use App\Models\ClinicDepartment;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Services\Doctor\DoctorService;
use App\Services\Subscription\PlanAccessService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DoctorController extends Controller
{
    public function __construct(
        private readonly DoctorService $doctors,
        private readonly PlanAccessService $plans,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Doctor::class);

        $filters = $request->only(['q', 'status', 'department_id']);

        return view('clinic.doctors.index', [
            'doctors' => $this->doctors->paginate($filters),
            'departments' => ClinicDepartment::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'planUsage' => $this->plans->summary(request()->user()->clinic)['limits']['doctors'],
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Doctor::class);

        return view('clinic.doctors.create', [
            'doctor' => new Doctor(['is_active' => true, 'slot_duration_minutes' => 15]),
            'departments' => $this->departments(),
        ]);
    }

    public function store(StoreDoctorRequest $request): RedirectResponse
    {
        $this->authorize('create', Doctor::class);

        $doctor = $this->doctors->create($request->validated());

        return redirect()
            ->route('clinic.doctors.show', $doctor)
            ->with('status', "Dr. {$doctor->user->name} added. Set up their weekly schedule next.");
    }

    public function show(Doctor $doctor): View
    {
        $this->authorize('view', $doctor);

        $doctor->load(['user', 'department']);

        return view('clinic.doctors.show', [
            'doctor' => $doctor,
            'schedules' => $doctor->schedules()->orderBy('start_time')->get()->groupBy('weekday'),
            'weekdays' => DoctorSchedule::WEEKDAYS,
            'leaves' => $doctor->leaves()
                ->whereDateFrom('end_date', today())
                ->orderBy('start_date')
                ->limit(10)
                ->get(),
        ]);
    }

    public function edit(Doctor $doctor): View
    {
        $this->authorize('update', $doctor);

        return view('clinic.doctors.edit', [
            'doctor' => $doctor->load('user'),
            'departments' => $this->departments(),
        ]);
    }

    public function update(UpdateDoctorRequest $request, Doctor $doctor): RedirectResponse
    {
        $this->authorize('update', $doctor);

        $this->doctors->update($doctor, $request->validated());

        return redirect()
            ->route('clinic.doctors.show', $doctor)
            ->with('status', 'Doctor updated.');
    }

    public function deactivate(Doctor $doctor): RedirectResponse
    {
        $this->authorize('deactivate', $doctor);

        $this->doctors->setActive($doctor, false);

        return back()->with('status', "Dr. {$doctor->user->name} deactivated.");
    }

    public function activate(Doctor $doctor): RedirectResponse
    {
        $this->authorize('update', $doctor);

        $this->doctors->setActive($doctor, true);

        return back()->with('status', "Dr. {$doctor->user->name} activated.");
    }

    /**
     * Schedule slots and leave / holiday status of the doctor on a date (?date=).
     */
    public function availability(Request $request, Doctor $doctor): JsonResponse
    {
        $this->authorize('view', $doctor);

        $date = $request->validate(['date' => ['nullable', 'date']])['date'] ?? today()->toDateString();

        return response()->json($this->doctors->availability($doctor, $date));
    }

    private function departments(): Collection
    {
        return ClinicDepartment::where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }
}
