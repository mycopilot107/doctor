<div class="row g-2 mb-2 medicine-row">
    <div class="col-md-3">
        <input type="text" name="items[{{ $i }}][medicine_name]" value="{{ $line['medicine_name'] ?? '' }}"
               class="form-control" placeholder="Medicine name" list="medicine-catalog" autocomplete="off"
               aria-label="Medicine name">
    </div>
    <div class="col-md-2 col-6">
        <input type="text" name="items[{{ $i }}][dosage]" value="{{ $line['dosage'] ?? '' }}"
               class="form-control" placeholder="Dosage" aria-label="Dosage">
    </div>
    <div class="col-md-2 col-6">
        <input type="text" name="items[{{ $i }}][frequency]" value="{{ $line['frequency'] ?? '' }}"
               class="form-control" placeholder="Frequency" aria-label="Frequency">
    </div>
    <div class="col-md-1 col-6">
        <input type="text" name="items[{{ $i }}][duration]" value="{{ $line['duration'] ?? '' }}"
               class="form-control" placeholder="Duration" aria-label="Duration">
    </div>
    <div class="col-md-2 col-6">
        <select name="items[{{ $i }}][food_timing]" class="form-select" aria-label="Food timing">
            <option value="">Food timing</option>
            @foreach (\App\Models\Prescription::foodTimingLabels() as $value => $label)
                <option value="{{ $value }}" @selected(($line['food_timing'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-1 col-10">
        <input type="text" name="items[{{ $i }}][instructions]" value="{{ $line['instructions'] ?? '' }}"
               class="form-control" placeholder="Notes" aria-label="Instructions">
    </div>
    <div class="col-md-1 col-2">
        <input type="hidden" name="items[{{ $i }}][medicine_id]" value="{{ $line['medicine_id'] ?? '' }}">
        <button type="button" class="btn btn-outline-danger btn-sm remove-medicine" aria-label="Remove medicine">&times;</button>
    </div>
</div>
