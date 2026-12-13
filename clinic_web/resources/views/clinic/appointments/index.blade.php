@extends('layouts.clinic')

@section('title', 'Appointments')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div class="d-flex align-items-center gap-2">
            <h2 class="h4 mb-0">Appointments</h2>
            <span class="text-secondary">{{ $day->format('D, d M Y') }}</span>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('clinic.appointments.calendar') }}" class="btn btn-outline-secondary btn-sm">Calendar</a>
            <a href="{{ route('clinic.opd.index') }}" class="btn btn-outline-secondary btn-sm">OPD queue</a>
            @can('create', \App\Models\Appointment::class)
                <a href="{{ route('clinic.appointments.create') }}" class="btn btn-primary btn-sm">Book appointment</a>
            @endcan
        </div>
    </div>

    @php($query = array_filter(request()->except(['page', 'date'])))
    <div class="btn-group btn-group-sm mb-3" role="group" aria-label="Quick day filter">
        <a href="{{ route('clinic.appointments.index', $query + ['date' => $day->copy()->subDay()->toDateString()]) }}" class="btn btn-outline-secondary">&laquo; Previous day</a>
        <a href="{{ route('clinic.appointments.index', $query + ['date' => today()->toDateString()]) }}" class="btn btn-outline-secondary {{ $day->isToday() ? 'active' : '' }}">Today</a>
        <a href="{{ route('clinic.appointments.index', $query + ['date' => today()->addDay()->toDateString()]) }}" class="btn btn-outline-secondary {{ $day->isSameDay(today()->addDay()) ? 'active' : '' }}">Tomorrow</a>
        <a href="{{ route('clinic.appointments.index', $query + ['date' => $day->copy()->addDay()->toDateString()]) }}" class="btn btn-outline-secondary">Next day &raquo;</a>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-sm-4 col-md-3">
            <input type="date" name="date" value="{{ $filters['date'] }}" class="form-control" aria-label="Date">
        </div>
        <div class="col-sm-4 col-md-3">
            <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Patient name, mobile, UHID" aria-label="Search patient">
        </div>
        @unless (auth()->user()->isDoctor())
            <div class="col-sm-4 col-md-2">
                <select name="doctor_id" class="form-select" aria-label="Doctor">
                    <option value="">All doctors</option>
                    @foreach ($doctors as $doctor)
                        <option value="{{ $doctor->id }}" @selected((string) $filters['doctor_id'] === (string) $doctor->id)>{{ $doctor->name }}</option>
                    @endforeach
                </select>
            </div>
        @endunless
        <div class="col-sm-4 col-md-2">
            <select name="status" class="form-select" aria-label="Status">
                <option value="">All statuses</option>
                @foreach ($statuses as $s)
                    <option value="{{ $s->value }}" @selected($filters['status'] === $s->value)>{{ $s->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto"><button class="btn btn-outline-secondary">Filter</button></div>
    </form>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Token</th><th>Date / time</th><th>Patient</th><th>Doctor</th><th>Status</th><th class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                    @forelse ($appointments as $appointment)
                        <tr>
                            <td class="fw-semibold">#{{ $appointment->token_number }}</td>
                            <td>
                                {{ $appointment->appointment_date->format('d M Y') }}
                                <span class="text-secondary small">{{ $appointment->slotLabel() }}</span>
                                @if ($appointment->visit_type === 'walk_in')
                                    <span class="badge text-bg-light border ms-1">Walk-in</span>
                                @endif
                            </td>
                            <td>
                                {{ $appointment->patient?->name }}
                                <div class="small text-secondary">{{ $appointment->patient?->uhid }}</div>
                            </td>
                            <td>{{ $appointment->doctor?->name }}</td>
                            <td><span class="badge text-bg-{{ $appointment->status->badgeClass() }}">{{ $appointment->status->label() }}</span></td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('clinic.appointments.show', $appointment) }}" class="btn btn-outline-secondary btn-sm">View</a>
                                @can('update', $appointment)
                                    @if ($appointment->status === \App\Enums\AppointmentStatus::Scheduled)
                                        <a href="{{ route('clinic.appointments.edit', $appointment) }}" class="btn btn-outline-secondary btn-sm">Reschedule</a>
                                    @endif
                                @endcan
                                @include('clinic.appointments._status_buttons')
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">No appointments for this selection.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $appointments->links() }}</div>
@endsection
