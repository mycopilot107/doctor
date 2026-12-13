@php($creating = ! $clinic->exists)

<div class="row g-3">
    <div class="col-md-6">
        <label for="name" class="form-label">Clinic name</label>
        <input type="text" id="name" name="name" value="{{ old('name', $clinic->name) }}"
               class="form-control @error('name') is-invalid @enderror" required>
        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="slug" class="form-label">Slug <span class="text-secondary small">(auto from name if blank)</span></label>
        <input type="text" id="slug" name="slug" value="{{ old('slug', $clinic->slug) }}"
               class="form-control @error('slug') is-invalid @enderror">
        @error('slug') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label for="phone" class="form-label">Phone</label>
        <input type="text" id="phone" name="phone" value="{{ old('phone', $clinic->phone) }}"
               class="form-control @error('phone') is-invalid @enderror">
        @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label for="email" class="form-label">Email</label>
        <input type="email" id="email" name="email" value="{{ old('email', $clinic->email) }}"
               class="form-control @error('email') is-invalid @enderror">
        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label for="gstin" class="form-label">GSTIN</label>
        <input type="text" id="gstin" name="gstin" maxlength="15" value="{{ old('gstin', $clinic->gstin) }}"
               class="form-control @error('gstin') is-invalid @enderror">
        @error('gstin') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-12">
        <label for="address" class="form-label">Address</label>
        <textarea id="address" name="address" rows="2"
                  class="form-control @error('address') is-invalid @enderror">{{ old('address', $clinic->address) }}</textarea>
        @error('address') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>

@if ($creating)
    <hr class="my-4">
    <h2 class="h6">Clinic owner login</h2>
    <div class="row g-3">
        <div class="col-md-6">
            <label for="owner_name" class="form-label">Owner name</label>
            <input type="text" id="owner_name" name="owner_name" value="{{ old('owner_name') }}"
                   class="form-control @error('owner_name') is-invalid @enderror" required>
            @error('owner_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="col-md-6">
            <label for="owner_email" class="form-label">Owner email</label>
            <input type="email" id="owner_email" name="owner_email" value="{{ old('owner_email') }}"
                   class="form-control @error('owner_email') is-invalid @enderror" required>
            @error('owner_email') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="col-md-6">
            <label for="owner_mobile" class="form-label">Owner mobile</label>
            <input type="text" id="owner_mobile" name="owner_mobile" value="{{ old('owner_mobile') }}"
                   class="form-control @error('owner_mobile') is-invalid @enderror">
            @error('owner_mobile') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="col-md-6">
            <label for="owner_password" class="form-label">Owner password</label>
            <input type="password" id="owner_password" name="owner_password" autocomplete="new-password"
                   class="form-control @error('owner_password') is-invalid @enderror" required>
            @error('owner_password') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
    </div>

    <hr class="my-4">
    <h2 class="h6">Trial (optional)</h2>
    <div class="row g-3">
        <div class="col-md-6">
            <label for="plan_id" class="form-label">Start a trial on plan</label>
            <select id="plan_id" name="plan_id" class="form-select @error('plan_id') is-invalid @enderror">
                <option value="">No subscription yet</option>
                @foreach ($plans as $plan)
                    <option value="{{ $plan->id }}" @selected(old('plan_id') == $plan->id)>
                        {{ $plan->name }} (₹{{ number_format($plan->price_monthly, 2) }}/mo)
                    </option>
                @endforeach
            </select>
            @error('plan_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="col-md-6">
            <label for="trial_days" class="form-label">Trial days</label>
            <input type="number" id="trial_days" name="trial_days" min="1" max="365" value="{{ old('trial_days', 14) }}"
                   class="form-control @error('trial_days') is-invalid @enderror">
            @error('trial_days') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
    </div>
@endif
