@extends('layouts.clinic')

@section('title', 'Appointment calendar')

@section('content')
    @php
        $isWeek = $view === 'week';
        $step = $isWeek ? 'week' : 'month';
        $previous = $isWeek ? $focus->copy()->subWeek() : $focus->copy()->subMonth();
        $next = $isWeek ? $focus->copy()->addWeek() : $focus->copy()->addMonth();
        $baseQuery = array_filter(['doctor_id' => $doctorId, 'view' => $view]);
        $days = [];
        for ($cursor = $from->copy(); $cursor->lte($to); $cursor->addDay()) {
            $days[] = $cursor->copy();
        }
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h2 class="h4 mb-0">
            {{ $isWeek ? $from->format('d M').' – '.$to->format('d M Y') : $focus->format('F Y') }}
        </h2>
        <div class="d-flex flex-wrap gap-2">
            <div class="btn-group btn-group-sm" role="group" aria-label="View">
                <a href="{{ route('clinic.appointments.calendar', array_merge($baseQuery, ['view' => 'month', 'date' => $focus->toDateString()])) }}"
                   class="btn btn-outline-secondary {{ $isWeek ? '' : 'active' }}">Month</a>
                <a href="{{ route('clinic.appointments.calendar', array_merge($baseQuery, ['view' => 'week', 'date' => $focus->toDateString()])) }}"
                   class="btn btn-outline-secondary {{ $isWeek ? 'active' : '' }}">Week</a>
            </div>
            <div class="btn-group btn-group-sm" role="group" aria-label="Navigate">
                <a href="{{ route('clinic.appointments.calendar', array_merge($baseQuery, ['date' => $previous->toDateString()])) }}" class="btn btn-outline-secondary">&laquo; Previous</a>
                <a href="{{ route('clinic.appointments.calendar', $baseQuery) }}" class="btn btn-outline-secondary">Today</a>
                <a href="{{ route('clinic.appointments.calendar', array_merge($baseQuery, ['date' => $next->toDateString()])) }}" class="btn btn-outline-secondary">Next &raquo;</a>
            </div>
            @can('create', \App\Models\Appointment::class)
                <a href="{{ route('clinic.appointments.create') }}" class="btn btn-primary btn-sm">Book appointment</a>
            @endcan
        </div>
    </div>

    @unless (auth()->user()->isDoctor())
        <form method="GET" class="row g-2 mb-3">
            <input type="hidden" name="view" value="{{ $view }}">
            <input type="hidden" name="date" value="{{ $focus->toDateString() }}">
            <div class="col-sm-5 col-md-3">
                <select name="doctor_id" class="form-select form-select-sm" aria-label="Doctor" onchange="this.form.submit()">
                    <option value="">All doctors</option>
                    @foreach ($doctors as $doctor)
                        <option value="{{ $doctor->id }}" @selected((string) $doctorId === (string) $doctor->id)>{{ $doctor->name }}</option>
                    @endforeach
                </select>
            </div>
        </form>
    @endunless

    @if ($isWeek)
        <div class="row g-3">
            @foreach ($days as $day)
                @php($items = $byDate->get($day->toDateString(), collect()))
                <div class="col-md-6 col-xl-4">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white d-flex justify-content-between">
                            <span class="fw-semibold {{ $day->isToday() ? 'text-success' : '' }}">{{ $day->format('D, d M') }}</span>
                            <span class="badge text-bg-secondary">{{ $items->count() }}</span>
                        </div>
                        <ul class="list-group list-group-flush">
                            @forelse ($items as $appointment)
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <a href="{{ route('clinic.appointments.show', $appointment) }}" class="text-decoration-none">
                                        <span class="fw-semibold">#{{ $appointment->token_number }}</span>
                                        {{ $appointment->patient?->name }}
                                        <span class="small text-secondary">{{ $appointment->slotLabel() }} · {{ $appointment->doctor?->name }}</span>
                                    </a>
                                    <span class="badge text-bg-{{ $appointment->status->badgeClass() }}">{{ $appointment->status->label() }}</span>
                                </li>
                            @empty
                                <li class="list-group-item text-secondary small">No appointments.</li>
                            @endforelse
                        </ul>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div class="cal-grid mb-4">
            @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $label)
                <div class="cal-head">{{ $label }}</div>
            @endforeach
            @foreach ($days as $day)
                @php($count = $counts->get($day->toDateString(), 0))
                <a href="{{ route('clinic.appointments.calendar', array_merge($baseQuery, ['date' => $day->toDateString()])) }}"
                   class="cal-day {{ $day->month !== $focus->month ? 'cal-outside' : '' }} {{ $day->isToday() ? 'cal-today' : '' }} {{ $day->isSameDay($focus) ? 'cal-selected' : '' }}">
                    <span class="cal-date">{{ $day->day }}</span>
                    @if ($count > 0)
                        <div class="mt-1"><span class="badge text-bg-primary">{{ $count }} {{ \Illuminate\Support\Str::plural('visit', $count) }}</span></div>
                    @endif
                </a>
            @endforeach
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold">{{ $focus->format('l, d M Y') }}</span>
                <a href="{{ route('clinic.appointments.index', ['date' => $focus->toDateString()]) }}" class="btn btn-outline-secondary btn-sm">Open in list</a>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light"><tr><th>Token</th><th>Time</th><th>Patient</th><th>Doctor</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($selectedDay as $appointment)
                            <tr>
                                <td class="fw-semibold">#{{ $appointment->token_number }}</td>
                                <td>{{ $appointment->slotLabel() ?? '-' }}</td>
                                <td>{{ $appointment->patient?->name }}</td>
                                <td>{{ $appointment->doctor?->name }}</td>
                                <td><span class="badge text-bg-{{ $appointment->status->badgeClass() }}">{{ $appointment->status->label() }}</span></td>
                                <td class="text-end"><a href="{{ route('clinic.appointments.show', $appointment) }}" class="btn btn-outline-secondary btn-sm">View</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-secondary py-3">No appointments on this day.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
