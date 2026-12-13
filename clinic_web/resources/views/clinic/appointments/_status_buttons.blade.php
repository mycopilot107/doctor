@php
    $labels = [
        'checked_in' => ['Check in', 'btn-outline-info'],
        'in_consult' => ['Start consult', 'btn-outline-warning'],
        'completed' => ['Complete', 'btn-outline-success'],
        'cancelled' => ['Cancel', 'btn-outline-danger'],
    ];
@endphp

@foreach ($appointment->status->allowedTransitions() as $next)
    @can('updateStatus', [$appointment, $next])
        <form method="POST" action="{{ route('clinic.appointments.status', $appointment) }}" class="d-inline"
              @if ($next === \App\Enums\AppointmentStatus::Cancelled)
                  data-confirm="Cancel token #{{ $appointment->token_number }} for {{ $appointment->patient?->name }}?"
                  data-confirm-title="Cancel appointment" data-confirm-button="Cancel appointment"
                  data-confirm-reason="note" data-confirm-reason-label="Reason (optional)"
              @endif>
            @csrf @method('PATCH')
            <input type="hidden" name="status" value="{{ $next->value }}">
            <button class="btn btn-sm {{ $labels[$next->value][1] }}">{{ $labels[$next->value][0] }}</button>
        </form>
    @endcan
@endforeach
