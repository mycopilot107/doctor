{{-- Expects $discount and $taxPercent defaults. --}}
<div class="col-md-3">
    <label for="discount" class="form-label">Discount (₹)</label>
    <input type="number" min="0" step="0.01" id="discount" name="discount"
           value="{{ old('discount', $discount) }}" class="form-control @error('discount') is-invalid @enderror">
    @error('discount') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
<div class="col-md-3">
    <label for="tax_percent" class="form-label">Tax / GST %</label>
    <input type="number" min="0" max="100" step="0.01" id="tax_percent" name="tax_percent"
           value="{{ old('tax_percent', $taxPercent) }}" class="form-control @error('tax_percent') is-invalid @enderror">
    @error('tax_percent') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
