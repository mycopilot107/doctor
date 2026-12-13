@extends('layouts.clinic')

@section('title', 'Prescriptions')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h2 class="h4 mb-0">Prescriptions</h2>
        @can('create', \App\Models\Prescription::class)
            <a href="{{ route('clinic.prescriptions.create') }}" class="btn btn-primary btn-sm">New prescription</a>
        @endcan
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-sm-6 col-md-2">
            <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Prescription no." aria-label="Prescription number">
        </div>
        <div class="col-sm-6 col-md-3">
            <select name="patient_id" class="form-select" aria-label="Patient">
                <option value="">All patients</option>
                @foreach ($patients as $patient)
                    <option value="{{ $patient->id }}" @selected((string) $filters['patient_id'] === (string) $patient->id)>{{ $patient->name }} ({{ $patient->uhid }})</option>
                @endforeach
            </select>
        </div>
        @if ($doctors->isNotEmpty())
            <div class="col-sm-6 col-md-2">
                <select name="doctor_id" class="form-select" aria-label="Doctor">
                    <option value="">All doctors</option>
                    @foreach ($doctors as $doctor)
                        <option value="{{ $doctor->id }}" @selected((string) $filters['doctor_id'] === (string) $doctor->id)>{{ $doctor->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="col-sm-6 col-md-2">
            <select name="status" class="form-select" aria-label="Status">
                <option value="">All statuses</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-6 col-md-2"><input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" aria-label="From date"></div>
        <div class="col-sm-6 col-md-2"><input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" aria-label="To date"></div>
        <div class="col-auto"><button class="btn btn-outline-secondary">Filter</button></div>
    </form>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Rx no</th><th>Date</th><th>Patient</th><th>Doctor</th><th>Diagnosis</th><th>Status</th><th class="text-end"></th></tr>
                </thead>
                <tbody>
                    @forelse ($prescriptions as $prescription)
                        <tr>
                            <td class="fw-semibold">{{ $prescription->prescription_no }}</td>
                            <td>{{ ($prescription->prescribed_at ?? $prescription->created_at)->format('d M Y') }}</td>
                            <td>
                                {{ $prescription->patient?->name }}
                                <div class="small text-secondary">{{ $prescription->patient?->uhid }}</div>
                            </td>
                            <td>{{ $prescription->doctor?->name }}</td>
                            <td>{{ \Illuminate\Support\Str::limit($prescription->diagnosis ?? '-', 50) }}</td>
                            <td><span class="badge text-bg-{{ $prescription->statusBadgeClass() }}">{{ $prescription->statusLabel() }}</span></td>
                            <td class="text-end">
                                <a href="{{ route('clinic.prescriptions.show', $prescription) }}" class="btn btn-outline-secondary btn-sm">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-secondary py-4">No prescriptions found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $prescriptions->links() }}</div>
@endsection
