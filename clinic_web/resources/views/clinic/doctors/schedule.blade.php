@extends('layouts.clinic')

@section('title', 'Schedule: '.$doctor->displayName())

@section('content')
    <h2 class="h4 mb-1">Weekly schedule</h2>
    <p class="text-secondary mb-3">{{ $doctor->displayName() }} · slots of {{ $doctor->slot_duration_minutes }} minutes</p>

    <form method="POST" action="{{ route('clinic.doctors.schedule.update', $doctor) }}" class="card border-0 shadow-sm">
        @csrf
        @method('PUT')
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Day</th><th>Working</th><th>Start</th><th>End</th><th>Max patients</th></tr>
                </thead>
                <tbody>
                    @foreach ($weekdays as $number => $label)
                        @php
                            $slot = $schedules->get($number);
                            $enabled = old("days.$number.enabled", $slot !== null ? 1 : 0);
                        @endphp
                        <tr>
                            <td class="fw-semibold">{{ $label }}</td>
                            <td>
                                <input type="hidden" name="days[{{ $number }}][enabled]" value="0">
                                <div class="form-check form-switch">
                                    <input type="checkbox" class="form-check-input" role="switch" id="day-{{ $number }}"
                                           name="days[{{ $number }}][enabled]" value="1" @checked((int) $enabled === 1)
                                           aria-label="{{ $label }} working">
                                </div>
                            </td>
                            <td>
                                <input type="time" name="days[{{ $number }}][start_time]" aria-label="{{ $label }} start"
                                       value="{{ old("days.$number.start_time", $slot?->startLabel() ?? '09:00') }}"
                                       class="form-control form-control-sm @error("days.$number.start_time") is-invalid @enderror">
                                @error("days.$number.start_time") <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </td>
                            <td>
                                <input type="time" name="days[{{ $number }}][end_time]" aria-label="{{ $label }} end"
                                       value="{{ old("days.$number.end_time", $slot?->endLabel() ?? '17:00') }}"
                                       class="form-control form-control-sm @error("days.$number.end_time") is-invalid @enderror">
                                @error("days.$number.end_time") <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </td>
                            <td style="max-width: 9rem;">
                                <input type="number" min="1" max="500" name="days[{{ $number }}][max_patients]" aria-label="{{ $label }} max patients"
                                       value="{{ old("days.$number.max_patients", $slot?->max_patients) }}"
                                       class="form-control form-control-sm" placeholder="No limit">
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary">Save schedule</button>
            <a href="{{ route('clinic.doctors.show', $doctor) }}" class="btn btn-outline-secondary">Back</a>
        </div>
    </form>
@endsection
