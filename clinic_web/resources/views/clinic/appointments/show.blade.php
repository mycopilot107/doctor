@extends('layouts.clinic')

@section('title', 'Appointment #'.$appointment->token_number)

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h2 class="h4 mb-0">
            Appointment <span class="text-secondary">#{{ $appointment->token_number }}</span>
            <span class="badge text-bg-{{ $appointment->status->badgeClass() }}">{{ $appointment->status->label() }}</span>
            @if ($appointment->visit_type === 'walk_in')
                <span class="badge text-bg-light border">Walk-in</span>
            @endif
        </h2>
        <div class="d-flex flex-wrap gap-2">
            @can('update', $appointment)
                @if ($appointment->status === \App\Enums\AppointmentStatus::Scheduled)
                    <a href="{{ route('clinic.appointments.edit', $appointment) }}" class="btn btn-outline-secondary btn-sm">Reschedule</a>
                @endif
            @endcan
            @include('clinic.appointments._status_buttons')
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-3">Patient</dt>
                <dd class="col-sm-9">
                    @if (auth()->user()->hasPermission('patients.view') && $appointment->patient)
                        <a href="{{ route('clinic.patients.show', $appointment->patient) }}">{{ $appointment->patient->name }}</a>
                    @else
                        {{ $appointment->patient?->name }}
                    @endif
                    <code class="ms-1">{{ $appointment->patient?->uhid }}</code>
                </dd>
                <dt class="col-sm-3">Doctor</dt><dd class="col-sm-9">{{ $appointment->doctor?->name }}</dd>
                <dt class="col-sm-3">Date</dt>
                <dd class="col-sm-9">{{ $appointment->appointment_date->format('d M Y') }} {{ $appointment->slotLabel() }}</dd>
                <dt class="col-sm-3">Queue token</dt>
                <dd class="col-sm-9">
                    #{{ $appointment->token_number }}
                    @if ($appointment->token)
                        <span class="badge text-bg-secondary ms-1">{{ ucfirst($appointment->token->status) }}</span>
                    @endif
                </dd>
                <dt class="col-sm-3">Notes</dt><dd class="col-sm-9">{!! nl2br(e($appointment->notes ?? '-')) !!}</dd>
            </dl>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2">
        @if ($appointment->consultation)
            @can('view', $appointment->consultation)
                <a href="{{ route('clinic.consultations.show', $appointment->consultation) }}" class="btn btn-outline-primary">View consultation</a>
            @endcan
        @else
            @can('record', [\App\Models\Consultation::class, $appointment])
                @unless ($appointment->status->isFinal())
                    <a href="{{ route('clinic.consultations.create', ['appointment_id' => $appointment->id]) }}" class="btn btn-primary">Start consultation</a>
                @endunless
            @endcan
        @endif

        @can('create', \App\Models\Invoice::class)
            @unless ($appointment->status === \App\Enums\AppointmentStatus::Cancelled)
                <a href="{{ route('clinic.invoices.create', ['appointment_id' => $appointment->id]) }}" class="btn btn-outline-primary">Create invoice</a>
            @endunless
        @endcan
    </div>
@endsection
