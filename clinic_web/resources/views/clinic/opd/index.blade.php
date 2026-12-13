@extends('layouts.clinic')

@section('title', 'OPD Queue')

@section('content')
    @php
        $day = \Illuminate\Support\Carbon::parse($date);
        $columns = [
            ['waiting', 'Waiting', 'opd-waiting'],
            ['in_consult', 'In consultation', 'opd-consult'],
            ['completed', 'Completed', 'opd-done'],
        ];
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div class="d-flex align-items-center gap-2">
            <h2 class="h4 mb-0">OPD queue</h2>
            <span class="text-secondary">{{ $day->format('D, d M Y') }}</span>
        </div>
        @can('create', \App\Models\Appointment::class)
            <a href="{{ route('clinic.appointments.create') }}" class="btn btn-primary btn-sm">Book / walk-in</a>
        @endcan
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-sm-4 col-md-3">
            <input type="date" name="date" value="{{ $date }}" class="form-control" aria-label="Date" onchange="this.form.submit()">
        </div>
        @unless (auth()->user()->isDoctor())
            <div class="col-sm-4 col-md-3">
                <select name="doctor_id" class="form-select" aria-label="Doctor" onchange="this.form.submit()">
                    <option value="">All doctors</option>
                    @foreach ($doctors as $doctor)
                        <option value="{{ $doctor->id }}" @selected((string) $doctorId === (string) $doctor->id)>{{ $doctor->name }}</option>
                    @endforeach
                </select>
            </div>
        @endunless
        <div class="col-auto">
            <button class="btn btn-outline-secondary">Refresh</button>
            <a href="{{ route('clinic.opd.index') }}" class="btn btn-link">Today</a>
        </div>
    </form>

    <div class="opd-board">
        @foreach ($columns as [$key, $title, $class])
            <section class="opd-column {{ $class }}" aria-label="{{ $title }}">
                <div class="opd-column-title">
                    <span>{{ $title }}</span>
                    <span class="badge text-bg-secondary">{{ $board[$key]->count() }}</span>
                </div>

                @forelse ($board[$key] as $appointment)
                    <div class="card opd-card mb-2">
                        <div class="card-body p-3">
                            <div class="d-flex align-items-start gap-3">
                                <span class="opd-token">{{ $appointment->token_number }}</span>
                                <div class="flex-grow-1">
                                    <div class="fw-semibold">{{ $appointment->patient?->name }}</div>
                                    <div class="small text-secondary">
                                        {{ $appointment->patient?->uhid }}
                                        @if ($appointment->slotLabel()) · {{ $appointment->slotLabel() }} @endif
                                    </div>
                                    <div class="small">Dr. {{ $appointment->doctor?->name }}</div>
                                </div>
                                <div class="text-end">
                                    <span class="badge text-bg-{{ $appointment->status->badgeClass() }}">{{ $appointment->status->label() }}</span>
                                    @if ($appointment->visit_type === 'walk_in')
                                        <div><span class="badge text-bg-light border mt-1">Walk-in</span></div>
                                    @endif
                                </div>
                            </div>
                            <div class="d-flex flex-wrap gap-1 mt-3">
                                <a href="{{ route('clinic.appointments.show', $appointment) }}" class="btn btn-outline-secondary btn-sm">View</a>
                                @if ($appointment->status === \App\Enums\AppointmentStatus::InConsult)
                                    @can('record', [\App\Models\Consultation::class, $appointment])
                                        <a href="{{ route('clinic.consultations.create', ['appointment_id' => $appointment->id]) }}" class="btn btn-primary btn-sm">Open consultation</a>
                                    @endcan
                                @endif
                                @include('clinic.appointments._status_buttons')
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="text-secondary small text-center py-4">Nobody here.</div>
                @endforelse
            </section>
        @endforeach
    </div>

    @if ($board['cancelled']->isNotEmpty())
        <div class="card border-0 shadow-sm mt-4">
            <div class="card-header bg-white fw-semibold">Cancelled ({{ $board['cancelled']->count() }})</div>
            <ul class="list-group list-group-flush">
                @foreach ($board['cancelled'] as $appointment)
                    <li class="list-group-item d-flex justify-content-between">
                        <span><span class="fw-semibold">#{{ $appointment->token_number }}</span> {{ $appointment->patient?->name }} · Dr. {{ $appointment->doctor?->name }}</span>
                        <a href="{{ route('clinic.appointments.show', $appointment) }}" class="small">View</a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
@endsection
