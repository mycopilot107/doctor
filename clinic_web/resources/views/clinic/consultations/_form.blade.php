<div class="mb-3 small text-secondary">
    Patient: <strong>{{ $appointment->patient?->name }}</strong> ({{ $appointment->patient?->uhid }}) ·
    Appointment #{{ $appointment->token_number }} on {{ $appointment->appointment_date->format('d M Y') }}
</div>

<div class="row g-3">
    <div class="col-12">
        <label for="chief_complaint" class="form-label">Chief complaint</label>
        <textarea id="chief_complaint" name="chief_complaint" rows="2"
                  class="form-control @error('chief_complaint') is-invalid @enderror">{{ old('chief_complaint', $consultation->chief_complaint) }}</textarea>
        @error('chief_complaint') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-12">
        <label for="diagnosis" class="form-label">Diagnosis</label>
        <textarea id="diagnosis" name="diagnosis" rows="2"
                  class="form-control @error('diagnosis') is-invalid @enderror">{{ old('diagnosis', $consultation->diagnosis) }}</textarea>
        @error('diagnosis') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-12">
        <label for="notes" class="form-label">Notes</label>
        <textarea id="notes" name="notes" rows="3"
                  class="form-control @error('notes') is-invalid @enderror">{{ old('notes', $consultation->notes) }}</textarea>
        @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>
