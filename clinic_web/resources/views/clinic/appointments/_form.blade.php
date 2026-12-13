<div class="row g-3">
    <div class="col-md-6">
        <label for="patient_id" class="form-label">Patient</label>
        <select id="patient_id" name="patient_id" class="form-select @error('patient_id') is-invalid @enderror" required>
            <option value="">Select patient</option>
            @foreach ($patients as $p)
                <option value="{{ $p->id }}" @selected((string) old('patient_id', $appointment->patient_id) === (string) $p->id)>
                    {{ $p->name }} — {{ $p->uhid }} ({{ $p->mobile }})
                </option>
            @endforeach
        </select>
        @error('patient_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="doctor_id" class="form-label">Doctor</label>
        <select id="doctor_id" name="doctor_id" class="form-select @error('doctor_id') is-invalid @enderror" required>
            <option value="">Select doctor</option>
            @foreach ($doctors as $d)
                <option value="{{ $d->id }}" @selected((string) old('doctor_id', $appointment->doctor_id) === (string) $d->id)>{{ $d->name }}</option>
            @endforeach
        </select>
        @error('doctor_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    @unless ($appointment->exists)
        <div class="col-12">
            <div class="form-check form-switch">
                <input type="hidden" name="walk_in" value="0">
                <input type="checkbox" class="form-check-input" role="switch" id="walk_in" name="walk_in" value="1"
                       @checked(old('walk_in', $appointment->visit_type === 'walk_in'))>
                <label class="form-check-label" for="walk_in">
                    Walk-in patient <span class="text-secondary small">(booked for today and checked in immediately)</span>
                </label>
            </div>
        </div>
    @endunless
    <div class="col-md-4">
        <label for="appointment_date" class="form-label">Date</label>
        <input type="date" id="appointment_date" name="appointment_date" min="{{ today()->toDateString() }}"
               value="{{ old('appointment_date', $appointment->appointment_date?->toDateString()) }}"
               class="form-control @error('appointment_date') is-invalid @enderror" required>
        @error('appointment_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label for="slot_time" class="form-label">Time <span class="text-secondary small">(optional)</span></label>
        <input type="time" id="slot_time" name="slot_time" value="{{ old('slot_time', $appointment->slotLabel()) }}"
               class="form-control @error('slot_time') is-invalid @enderror">
        @error('slot_time') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-12">
        <label for="notes" class="form-label">Notes</label>
        <textarea id="notes" name="notes" rows="2"
                  class="form-control @error('notes') is-invalid @enderror">{{ old('notes', $appointment->notes) }}</textarea>
        @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>

@unless ($appointment->exists)
    @push('scripts')
        <script>
            (function () {
                const walkIn = document.getElementById('walk_in');
                const date = document.getElementById('appointment_date');
                const time = document.getElementById('slot_time');

                if (!walkIn) {
                    return;
                }

                function sync() {
                    date.disabled = walkIn.checked;
                    time.disabled = walkIn.checked;

                    if (walkIn.checked) {
                        date.value = @json(today()->toDateString());
                        time.value = '';
                    }
                }

                walkIn.addEventListener('change', sync);
                sync();
            })();
        </script>
    @endpush
@endunless
