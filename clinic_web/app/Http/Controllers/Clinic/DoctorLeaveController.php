<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\StoreDoctorLeaveRequest;
use App\Http\Requests\Clinic\UpdateDoctorLeaveRequest;
use App\Models\Doctor;
use App\Models\DoctorLeave;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DoctorLeaveController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Doctor::class);

        $doctorId = $request->query('doctor_id');
        $period = $request->query('period', 'upcoming');

        $leaves = DoctorLeave::query()
            ->with('doctor.user')
            ->when($doctorId, fn (Builder $query) => $query->where('doctor_id', $doctorId))
            ->when($period === 'upcoming', fn (Builder $query) => $query->whereDateFrom('end_date', today()))
            ->when($period === 'past', fn (Builder $query) => $query->where('end_date', '<', today()->toDateString()))
            ->orderBy('start_date', $period === 'past' ? 'desc' : 'asc')
            ->paginate(15)
            ->withQueryString();

        return view('clinic.leaves.index', [
            'leaves' => $leaves,
            'doctors' => $this->doctors(),
            'doctorId' => $doctorId,
            'period' => $period,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Doctor::class);

        return view('clinic.leaves.create', [
            'leave' => new DoctorLeave([
                'doctor_id' => $request->query('doctor_id'),
                'status' => 'approved',
            ]),
            'doctors' => $this->doctors(),
        ]);
    }

    public function store(StoreDoctorLeaveRequest $request): RedirectResponse
    {
        $this->authorize('create', Doctor::class);

        DoctorLeave::create($request->validated());

        return redirect()
            ->route('clinic.leaves.index')
            ->with('status', 'Leave recorded.');
    }

    public function edit(DoctorLeave $leave): View
    {
        $this->authorize('update', $leave->doctor);

        return view('clinic.leaves.edit', [
            'leave' => $leave,
            'doctors' => $this->doctors(),
        ]);
    }

    public function update(UpdateDoctorLeaveRequest $request, DoctorLeave $leave): RedirectResponse
    {
        $this->authorize('update', $leave->doctor);

        $leave->update($request->validated());

        return redirect()
            ->route('clinic.leaves.index')
            ->with('status', 'Leave updated.');
    }

    public function destroy(DoctorLeave $leave): RedirectResponse
    {
        $this->authorize('update', $leave->doctor);

        $leave->delete();

        return redirect()
            ->route('clinic.leaves.index')
            ->with('status', 'Leave removed.');
    }

    private function doctors(): Collection
    {
        return Doctor::with('user')->where('is_active', true)->get()->sortBy(fn (Doctor $doctor) => $doctor->displayName())->values();
    }
}
