@extends('layouts.clinic')

@section('title', 'Patients')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h2 class="h4 mb-0">Patients</h2>
        @can('create', \App\Models\Patient::class)
            <a href="{{ route('clinic.patients.create') }}" class="btn btn-primary btn-sm">Register patient</a>
        @endcan
    </div>

    <form method="GET" class="row g-2 mb-3 align-items-end">
        <div class="col-md-4">
            <label for="q" class="form-label small text-secondary mb-1">Search</label>
            <input type="search" id="q" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Name, mobile or UHID">
        </div>
        <div class="col-sm-4 col-md-2">
            <label for="gender" class="form-label small text-secondary mb-1">Gender</label>
            <select id="gender" name="gender" class="form-select">
                <option value="">All</option>
                @foreach (\App\Models\Patient::GENDERS as $g)
                    <option value="{{ $g }}" @selected($filters['gender'] === $g)>{{ ucfirst($g) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-4 col-md-2">
            <label for="from" class="form-label small text-secondary mb-1">Registered from</label>
            <input type="date" id="from" name="from" value="{{ $filters['from'] }}" class="form-control">
        </div>
        <div class="col-sm-4 col-md-2">
            <label for="to" class="form-label small text-secondary mb-1">To</label>
            <input type="date" id="to" name="to" value="{{ $filters['to'] }}" class="form-control">
        </div>
        <div class="col-auto d-flex gap-2">
            <button class="btn btn-outline-secondary">Filter</button>
            <a href="{{ route('clinic.patients.index') }}" class="btn btn-link">Reset</a>
        </div>
    </form>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>UHID</th><th>Name</th><th>Mobile</th><th>Age / Gender</th><th>Registered</th><th class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                    @forelse ($patients as $patient)
                        <tr>
                            <td><code>{{ $patient->uhid }}</code></td>
                            <td class="fw-semibold">{{ $patient->name }}</td>
                            <td>{{ $patient->mobile }}</td>
                            <td>{{ $patient->age ?? '-' }} / {{ $patient->gender ? ucfirst($patient->gender) : '-' }}</td>
                            <td class="small text-secondary">{{ $patient->created_at->format('d M Y') }}</td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('clinic.patients.show', $patient) }}" class="btn btn-outline-secondary btn-sm">View</a>
                                @can('update', $patient)
                                    <a href="{{ route('clinic.patients.edit', $patient) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">No patients found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $patients->links() }}</div>
@endsection
