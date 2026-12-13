@php
    // $flat: single-line form posting plain field names (add medicine to an existing consultation).
    $flat = $flat ?? false;
    $name = fn (string $field): string => $flat ? $field : "prescriptions[{$i}][{$field}]";
@endphp
<div class="row g-2 mb-2 medicine-row">
    <div class="col-md-3">
        <input type="text" name="{{ $name('medicine_name') }}" value="{{ $line['medicine_name'] ?? '' }}"
               class="form-control" placeholder="Medicine" @required($flat)>
    </div>
    <div class="col-md-2">
        <input type="text" name="{{ $name('dosage') }}" value="{{ $line['dosage'] ?? '' }}"
               class="form-control" placeholder="Dosage">
    </div>
    <div class="col-md-2">
        <input type="text" name="{{ $name('frequency') }}" value="{{ $line['frequency'] ?? '' }}"
               class="form-control" placeholder="Frequency">
    </div>
    <div class="col-md-1">
        <input type="text" name="{{ $name('duration') }}" value="{{ $line['duration'] ?? '' }}"
               class="form-control" placeholder="Duration">
    </div>
    <div class="col-md-2">
        <select name="{{ $name('food_timing') }}" class="form-select" aria-label="Food timing">
            <option value="">Food timing</option>
            @foreach (\App\Models\Prescription::foodTimingLabels() as $value => $label)
                <option value="{{ $value }}" @selected(($line['food_timing'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-{{ $flat ? 2 : 1 }}">
        <input type="text" name="{{ $name('instructions') }}" value="{{ $line['instructions'] ?? '' }}"
               class="form-control" placeholder="Instructions">
    </div>
    @unless ($flat)
        <div class="col-md-1">
            <button type="button" class="btn btn-outline-danger btn-sm remove-medicine">&times;</button>
        </div>
    @endunless
</div>
