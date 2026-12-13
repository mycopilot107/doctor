@extends('layouts.clinic')

@section('title', $doctor->displayName())

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h2 class="h4 mb-1">
                {{ $doctor->displayName() }}
                <span class="badge text-bg-{{ $doctor->is_active ? 'success' : 'secondary' }}">{{ $doctor->is_active ? 'Active' : 'Inactive' }}</span>
            </h2>
            <div class="text-secondary small">{{ $doctor->specialization ?? 'No specialization set' }}</div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('clinic.doctors.schedule.edit', $doctor) }}" class="btn btn-primary btn-sm">Edit schedule</a>
            <a href="{{ route('clinic.doctors.edit', $doctor) }}" class="btn btn-outline-secondary btn-sm">Edit profile</a>
            <a href="{{ route('clinic.leaves.create', ['doctor_id' => $doctor->id]) }}" class="btn btn-outline-secondary btn-sm">Add leave</a>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Profile</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-5">Email</dt><dd class="col-sm-7">{{ $doctor->user?->email ?? '-' }}</dd>
                        <dt class="col-sm-5">Mobile</dt><dd class="col-sm-7">{{ $doctor->user?->mobile ?? '-' }}</dd>
                        <dt class="col-sm-5">Qualification</dt><dd class="col-sm-7">{{ $doctor->qualification ?? '-' }}</dd>
                        <dt class="col-sm-5">Registration no.</dt><dd class="col-sm-7">{{ $doctor->registration_no ?? '-' }}</dd>
                        <dt class="col-sm-5">Experience</dt><dd class="col-sm-7">{{ $doctor->experience_years !== null ? $doctor->experience_years.' yrs' : '-' }}</dd>
                        <dt class="col-sm-5">Consultation fee</dt>
                        <dd class="col-sm-7">{{ $doctor->consultation_fee !== null ? '₹'.number_format($doctor->consultation_fee, 2) : '-' }}</dd>
                        <dt class="col-sm-5">Slot duration</dt><dd class="col-sm-7">{{ $doctor->slot_duration_minutes }} min</dd>
                        <dt class="col-sm-5">Department</dt><dd class="col-sm-7">{{ $doctor->department?->name ?? '-' }}</dd>
                    </dl>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold">Check availability</div>
                <div class="card-body">
                    <div class="input-group">
                        <input type="date" id="availability-date" class="form-control" value="{{ today()->toDateString() }}" aria-label="Date">
                        <button type="button" class="btn btn-outline-secondary" id="availability-check"
                                data-url="{{ route('clinic.doctors.availability', $doctor) }}">Check</button>
                    </div>
                    <div id="availability-result" class="mt-3 small" aria-live="polite"></div>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Weekly schedule</div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light"><tr><th>Day</th><th>Hours</th><th class="text-end">Max patients</th></tr></thead>
                        <tbody>
                            @foreach ($weekdays as $number => $label)
                                @php($slots = $schedules->get($number, collect()))
                                <tr>
                                    <td>{{ $label }}</td>
                                    <td>
                                        @forelse ($slots as $slot)
                                            {{ $slot->startLabel() }} – {{ $slot->endLabel() }}@unless ($loop->last), @endunless
                                        @empty
                                            <span class="text-secondary">Off</span>
                                        @endforelse
                                    </td>
                                    <td class="text-end">{{ $slots->first()?->max_patients ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold">Upcoming leaves</div>
                <ul class="list-group list-group-flush">
                    @forelse ($leaves as $leave)
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <span>
                                {{ $leave->start_date->format('d M') }} – {{ $leave->end_date->format('d M Y') }}
                                <span class="small text-secondary">{{ $leave->reason }}</span>
                            </span>
                            <span class="d-flex align-items-center gap-2">
                                <span class="badge text-bg-{{ $leave->status === 'approved' ? 'success' : ($leave->status === 'rejected' ? 'danger' : 'warning') }}">{{ ucfirst($leave->status) }}</span>
                                <a href="{{ route('clinic.leaves.edit', $leave) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                            </span>
                        </li>
                    @empty
                        <li class="list-group-item text-secondary">No upcoming leaves.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            const button = document.getElementById('availability-check');
            const input = document.getElementById('availability-date');
            const result = document.getElementById('availability-result');

            button.addEventListener('click', async function () {
                result.textContent = 'Checking…';

                try {
                    const response = await fetch(button.dataset.url + '?date=' + encodeURIComponent(input.value), {
                        headers: { 'Accept': 'application/json' },
                    });
                    const data = await response.json();

                    if (!response.ok) {
                        throw new Error(data.message || 'Could not check availability.');
                    }

                    const slots = data.schedules.map((s) => s.start + ' – ' + s.end).join(', ');
                    result.className = 'mt-3 small ' + (data.available ? 'text-success' : 'text-danger');
                    result.textContent = data.weekday + ': ' + (data.available
                        ? 'available (' + slots + ')'
                        : 'not available — ' + data.reason);
                } catch (error) {
                    result.className = 'mt-3 small text-danger';
                    result.textContent = error.message;
                }
            });
        })();
    </script>
@endpush
