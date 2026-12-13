{{--
    Shared prescription content fields. Everything is typed by the treating
    doctor; nothing is pre-filled or suggested by the system.
    Expects: $prescription, $medicineNames
--}}
<div class="alert alert-info small" role="note">
    Prescription content is entered and approved by the treating doctor. This system does not generate medical advice.
</div>

<div class="row g-3">
    <div class="col-12">
        <label for="symptoms" class="form-label">Symptoms</label>
        <textarea id="symptoms" name="symptoms" rows="2"
                  class="form-control @error('symptoms') is-invalid @enderror">{{ old('symptoms', $prescription->symptoms) }}</textarea>
        @error('symptoms') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-12">
        <label for="diagnosis" class="form-label">Diagnosis</label>
        <textarea id="diagnosis" name="diagnosis" rows="2"
                  class="form-control @error('diagnosis') is-invalid @enderror">{{ old('diagnosis', $prescription->diagnosis) }}</textarea>
        @error('diagnosis') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-12">
        <label for="clinical_notes" class="form-label">Clinical notes</label>
        <textarea id="clinical_notes" name="clinical_notes" rows="3"
                  class="form-control @error('clinical_notes') is-invalid @enderror">{{ old('clinical_notes', $prescription->clinical_notes) }}</textarea>
        @error('clinical_notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>

<hr class="my-4">
<div class="d-flex justify-content-between align-items-center mb-2">
    <h2 class="h6 mb-0">Medicines</h2>
    <button type="button" class="btn btn-outline-secondary btn-sm" id="add-medicine">Add medicine</button>
</div>
<div class="d-none d-md-flex row g-2 mb-1 small text-secondary fw-semibold">
    <div class="col-md-3">Medicine</div><div class="col-md-2">Dosage</div><div class="col-md-2">Frequency</div>
    <div class="col-md-1">Duration</div><div class="col-md-2">Food timing</div><div class="col-md-1">Notes</div>
</div>

@php
    $itemLines = old('items', $prescription->exists
        ? $prescription->items->map(fn ($item) => $item->only(['medicine_id', 'medicine_name', 'dosage', 'frequency', 'duration', 'food_timing', 'instructions']))->all()
        : []);
    if ($itemLines === []) {
        $itemLines = [[]];
    }
@endphp
<div id="medicine-rows">
    @foreach ($itemLines as $i => $line)
        @include('clinic.prescriptions._medicine_row', ['i' => $i, 'line' => $line])
    @endforeach
</div>
@error('items') <div class="text-danger small mb-2">{{ $message }}</div> @enderror

<datalist id="medicine-catalog">
    @foreach ($medicineNames as $medicineName)
        <option value="{{ $medicineName }}"></option>
    @endforeach
</datalist>

<template id="medicine-template">
    @include('clinic.prescriptions._medicine_row', ['i' => '__INDEX__', 'line' => []])
</template>

<hr class="my-4">
<div class="row g-3">
    <div class="col-12">
        <label for="lab_recommendations" class="form-label">Lab recommendations</label>
        <textarea id="lab_recommendations" name="lab_recommendations" rows="2"
                  class="form-control @error('lab_recommendations') is-invalid @enderror">{{ old('lab_recommendations', $prescription->lab_recommendations) }}</textarea>
        @error('lab_recommendations') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label for="follow_up_date" class="form-label">Follow-up date</label>
        <input type="date" id="follow_up_date" name="follow_up_date" @unless ($prescription->exists) min="{{ today()->toDateString() }}" @endunless
               value="{{ old('follow_up_date', $prescription->follow_up_date?->toDateString()) }}"
               class="form-control @error('follow_up_date') is-invalid @enderror">
        @error('follow_up_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-8">
        <label for="follow_up_instructions" class="form-label">Follow-up instructions</label>
        <textarea id="follow_up_instructions" name="follow_up_instructions" rows="2"
                  class="form-control @error('follow_up_instructions') is-invalid @enderror">{{ old('follow_up_instructions', $prescription->follow_up_instructions) }}</textarea>
        @error('follow_up_instructions') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>

@push('scripts')
    <script>
        (function () {
            const rows = document.getElementById('medicine-rows');
            const template = document.getElementById('medicine-template').innerHTML;
            let index = rows.querySelectorAll('.medicine-row').length;

            document.getElementById('add-medicine').addEventListener('click', function () {
                rows.insertAdjacentHTML('beforeend', template.replaceAll('__INDEX__', index++));
            });

            rows.addEventListener('click', function (event) {
                if (event.target.matches('.remove-medicine')) {
                    event.target.closest('.medicine-row').remove();
                }
            });
        })();
    </script>
@endpush
