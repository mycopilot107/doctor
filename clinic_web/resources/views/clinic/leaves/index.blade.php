@extends('layouts.clinic')

@section('title', 'Doctor leaves')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h2 class="h4 mb-0">Doctor leaves</h2>
        <a href="{{ route('clinic.leaves.create') }}" class="btn btn-primary btn-sm">Add leave</a>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-sm-5 col-md-3">
            <select name="doctor_id" class="form-select" aria-label="Doctor">
                <option value="">All doctors</option>
                @foreach ($doctors as $doctor)
                    <option value="{{ $doctor->id }}" @selected((string) $doctorId === (string) $doctor->id)>{{ $doctor->displayName() }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-4 col-md-2">
            <select name="period" class="form-select" aria-label="Period">
                <option value="upcoming" @selected($period === 'upcoming')>Upcoming</option>
                <option value="past" @selected($period === 'past')>Past</option>
                <option value="all" @selected($period === 'all')>All</option>
            </select>
        </div>
        <div class="col-auto"><button class="btn btn-outline-secondary">Filter</button></div>
    </form>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Doctor</th><th>From</th><th>To</th><th>Reason</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                    @forelse ($leaves as $leave)
                        <tr>
                            <td class="fw-semibold">{{ $leave->doctor?->displayName() }}</td>
                            <td>{{ $leave->start_date->format('d M Y') }}</td>
                            <td>{{ $leave->end_date->format('d M Y') }}</td>
                            <td>{{ $leave->reason ?? '-' }}</td>
                            <td>
                                <span class="badge text-bg-{{ $leave->status === 'approved' ? 'success' : ($leave->status === 'rejected' ? 'danger' : 'warning') }}">{{ ucfirst($leave->status) }}</span>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('clinic.leaves.edit', $leave) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                                <form method="POST" action="{{ route('clinic.leaves.destroy', $leave) }}" class="d-inline"
                                      data-confirm="Remove this leave for {{ $leave->doctor?->displayName() }}?"
                                      data-confirm-title="Remove leave" data-confirm-button="Remove">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-outline-danger btn-sm">Remove</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">No leaves found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $leaves->links() }}</div>
@endsection
