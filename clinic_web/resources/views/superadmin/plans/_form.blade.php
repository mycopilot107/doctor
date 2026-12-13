@php
    $limitFields = [
        'max_users' => 'Max users',
        'max_doctors' => 'Max doctors',
        'max_staff' => 'Max staff',
        'max_patients' => 'Max patients',
        'max_storage_mb' => 'Storage (MB)',
    ];
@endphp

<div class="row g-3">
    <div class="col-md-6">
        <label for="name" class="form-label">Name</label>
        <input type="text" id="name" name="name" value="{{ old('name', $plan->name) }}"
               class="form-control @error('name') is-invalid @enderror" required>
        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="slug" class="form-label">Slug <span class="text-secondary small">(auto from name if blank)</span></label>
        <input type="text" id="slug" name="slug" value="{{ old('slug', $plan->slug) }}"
               class="form-control @error('slug') is-invalid @enderror">
        @error('slug') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-12">
        <label for="description" class="form-label">Description</label>
        <textarea id="description" name="description" rows="2"
                  class="form-control @error('description') is-invalid @enderror">{{ old('description', $plan->description) }}</textarea>
        @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>

<hr class="my-4">
<h2 class="h6">Pricing</h2>
<div class="row g-3">
    <div class="col-md-3">
        <label for="price_monthly" class="form-label">Price per month</label>
        <input type="number" step="0.01" min="0" id="price_monthly" name="price_monthly"
               value="{{ old('price_monthly', $plan->price_monthly) }}"
               class="form-control @error('price_monthly') is-invalid @enderror" required>
        @error('price_monthly') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-3">
        <label for="price_yearly" class="form-label">Price per year <span class="text-secondary small">(blank = no yearly option)</span></label>
        <input type="number" step="0.01" min="0" id="price_yearly" name="price_yearly"
               value="{{ old('price_yearly', $plan->price_yearly) }}"
               class="form-control @error('price_yearly') is-invalid @enderror">
        @error('price_yearly') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-2">
        <label for="currency" class="form-label">Currency</label>
        <input type="text" id="currency" name="currency" maxlength="3" value="{{ old('currency', $plan->currency ?? 'INR') }}"
               class="form-control text-uppercase @error('currency') is-invalid @enderror" required>
        @error('currency') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-2">
        <label for="trial_days" class="form-label">Trial days</label>
        <input type="number" min="0" max="365" id="trial_days" name="trial_days"
               value="{{ old('trial_days', $plan->trial_days ?? 0) }}"
               class="form-control @error('trial_days') is-invalid @enderror" required>
        @error('trial_days') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-2 d-flex align-items-end">
        <div class="form-check mb-2">
            <input type="checkbox" class="form-check-input" id="is_free" name="is_free" value="1"
                   @checked(old('is_free', $plan->is_free))>
            <label class="form-check-label" for="is_free">Free plan</label>
        </div>
    </div>
</div>

<hr class="my-4">
<h2 class="h6">Limits <span class="text-secondary small fw-normal">(leave blank for unlimited, 0 = not allowed)</span></h2>
<div class="row g-3">
    @foreach ($limitFields as $field => $label)
        <div class="col-6 col-md">
            <label for="{{ $field }}" class="form-label">{{ $label }}</label>
            <input type="number" min="0" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $plan->{$field}) }}"
                   class="form-control @error($field) is-invalid @enderror">
            @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
    @endforeach
</div>

<hr class="my-4">
<h2 class="h6">Included features <span class="text-secondary small fw-normal">(enforced by the backend; patients and appointments are always included)</span></h2>
@php
    $selectedCapabilities = old('capabilities', $plan->exists ? ($plan->capabilities ?? \App\Enums\PlanFeature::values()) : []);
@endphp
<input type="hidden" name="capabilities_submitted" value="1">
<div class="row g-2">
    @foreach (\App\Enums\PlanFeature::cases() as $feature)
        <div class="col-md-6">
            <div class="form-check">
                <input type="checkbox" class="form-check-input" id="cap_{{ $feature->value }}" name="capabilities[]"
                       value="{{ $feature->value }}" @checked(in_array($feature->value, (array) $selectedCapabilities, true))>
                <label class="form-check-label" for="cap_{{ $feature->value }}">
                    {{ $feature->label() }} <span class="text-secondary small">- {{ $feature->description() }}</span>
                </label>
            </div>
        </div>
    @endforeach
</div>

<hr class="my-4">
<div class="row g-3">
    <div class="col-12">
        <label for="features" class="form-label">Features <span class="text-secondary small">(one per line)</span></label>
        <textarea id="features" name="features" rows="5"
                  class="form-control @error('features') is-invalid @enderror">{{ old('features', implode("\n", $plan->features ?? [])) }}</textarea>
        @error('features') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-12">
        <div class="form-check">
            <input type="checkbox" class="form-check-input" id="is_active" name="is_active" value="1"
                   @checked(old('is_active', $plan->is_active))>
            <label class="form-check-label" for="is_active">Active (available for purchase)</label>
        </div>
    </div>
</div>
