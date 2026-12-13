@extends('layouts.clinic')

@section('title', 'Doctors')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h2 class="h4 mb-0">Doctors</h2>
        <div class="d-flex align-items-center gap-3">
            @include('clinic.subscription._usage-note', ['usage' => $planUsage, 'noun' => 'doctors'])
            @can('create', \App\Models\Doctor::class)
                <a href="{{ route('clinic.doctors.create') }}" class="btn btn-primary btn-sm @if ($planUsage['at_limit']) disabled @endif"
                   @if ($planUsage['at_limit']) aria-disabled="true" @endif>Add doctor</a>
            @endcan
        </div>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-sm-5 col-md-4">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Name, email, specialization" aria-label="Search">
        </div>
        <div class="col-sm-3 col-md-2">
            <select name="status" class="form-select" aria-label="Status">
                <option value="">All</option>
                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option>
            </select>
        </div>
        @if ($departments->isNotEmpty())
            <div class="col-sm-4 col-md-3">
                <select name="department_id" class="form-select" aria-label="Department">
                    <option value="">All departments</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}" @selected((string) ($filters['department_id'] ?? '') === (string) $department->id)>{{ $department->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="col-auto"><button class="btn btn-outline-secondary">Filter</button></div>
    </form>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Doctor</th><th>Specialization</th><th>Reg. no.</th><th class="text-end">Fee</th><th>Status</th><th class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                    @forelse ($doctors as $doctor)
                        <tr>
                            <td>
                                <a href="{{ route('clinic.doctors.show', $doctor) }}" class="fw-semibold text-decoration-none">{{ $doctor->displayName() }}</a>
                                <div class="small text-secondary">{{ $doctor->user?->email }}</div>
                            </td>
                            <td>
                                {{ $doctor->specialization ?? '-' }}
                                @if ($doctor->qualification)<div class="small text-secondary">{{ $doctor->qualification }}</div>@endif
                            </td>
                            <td>{{ $doctor->registration_no ?? '-' }}</td>
                            <td class="text-end">{{ $doctor->consultation_fee !== null ? '₹'.number_format($doctor->consultation_fee, 2) : '-' }}</td>
                            <td>
                                <span class="badge text-bg-{{ $doctor->is_active ? 'success' : 'secondary' }}">{{ $doctor->is_active ? 'Active' : 'Inactive' }}</span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('clinic.doctors.schedule.edit', $doctor) }}" class="btn btn-outline-secondary btn-sm">Schedule</a>
                                <a href="{{ route('clinic.doctors.edit', $doctor) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                                @if ($doctor->is_active)
                                    @can('deactivate', $doctor)
                                        <form method="POST" action="{{ route('clinic.doctors.deactivate', $doctor) }}" class="d-inline"
                                              data-confirm="{{ $doctor->displayName() }} will no longer be able to sign in or take new appointments."
                                              data-confirm-title="Deactivate doctor" data-confirm-button="Deactivate">
                                            @csrf @method('PATCH')
                                            <button class="btn btn-outline-danger btn-sm">Deactivate</button>
                                        </form>
                                    @endcan
                                @else
                                    <form method="POST" action="{{ route('clinic.doctors.activate', $doctor) }}" class="d-inline">
                                        @csrf @method('PATCH')
                                        <button class="btn btn-outline-success btn-sm">Activate</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">No doctors yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $doctors->links() }}</div>
@endsection
