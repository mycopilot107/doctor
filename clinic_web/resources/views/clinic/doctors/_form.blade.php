@php($editing = $doctor->exists)
@php($user = $doctor->user)

<div class="row g-3">
    <div class="col-12"><h2 class="h6 text-secondary text-uppercase mb-0">Login</h2></div>
    <div class="col-md-6">
        <label for="name" class="form-label">Name</label>
        <input type="text" id="name" name="name" value="{{ old('name', $user?->name) }}"
               class="form-control @error('name') is-invalid @enderror" required>
        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="email" class="form-label">Email</label>
        <input type="email" id="email" name="email" value="{{ old('email', $user?->email) }}"
               class="form-control @error('email') is-invalid @enderror" required>
        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="mobile" class="form-label">Mobile</label>
        <input type="text" id="mobile" name="mobile" value="{{ old('mobile', $user?->mobile) }}"
               class="form-control @error('mobile') is-invalid @enderror">
        @error('mobile') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="password" class="form-label">
            Password @if ($editing) <span class="text-secondary small">(leave blank to keep)</span> @endif
        </label>
        <input type="password" id="password" name="password" autocomplete="new-password"
               class="form-control @error('password') is-invalid @enderror" @required(! $editing)>
        @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="col-12 mt-4"><h2 class="h6 text-secondary text-uppercase mb-0">Professional profile</h2></div>
    <div class="col-md-6">
        <label for="specialization" class="form-label">Specialization</label>
        <input type="text" id="specialization" name="specialization" value="{{ old('specialization', $doctor->specialization) }}"
               class="form-control @error('specialization') is-invalid @enderror" placeholder="e.g. General Physician">
        @error('specialization') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="qualification" class="form-label">Qualification</label>
        <input type="text" id="qualification" name="qualification" value="{{ old('qualification', $doctor->qualification) }}"
               class="form-control @error('qualification') is-invalid @enderror" placeholder="e.g. MBBS, MD">
        @error('qualification') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label for="registration_no" class="form-label">Registration no.</label>
        <input type="text" id="registration_no" name="registration_no" value="{{ old('registration_no', $doctor->registration_no) }}"
               class="form-control @error('registration_no') is-invalid @enderror">
        @error('registration_no') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label for="experience_years" class="form-label">Experience (years)</label>
        <input type="number" min="0" max="80" id="experience_years" name="experience_years"
               value="{{ old('experience_years', $doctor->experience_years) }}"
               class="form-control @error('experience_years') is-invalid @enderror">
        @error('experience_years') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label for="consultation_fee" class="form-label">Consultation fee (₹)</label>
        <input type="number" min="0" step="0.01" id="consultation_fee" name="consultation_fee"
               value="{{ old('consultation_fee', $doctor->consultation_fee) }}"
               class="form-control @error('consultation_fee') is-invalid @enderror">
        @error('consultation_fee') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label for="slot_duration_minutes" class="form-label">Slot duration (minutes)</label>
        <input type="number" min="5" max="240" step="5" id="slot_duration_minutes" name="slot_duration_minutes"
               value="{{ old('slot_duration_minutes', $doctor->slot_duration_minutes) }}"
               class="form-control @error('slot_duration_minutes') is-invalid @enderror" required>
        @error('slot_duration_minutes') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    @if ($departments->isNotEmpty())
        <div class="col-md-4">
            <label for="department_id" class="form-label">Department <span class="text-secondary small">(optional)</span></label>
            <select id="department_id" name="department_id" class="form-select @error('department_id') is-invalid @enderror">
                <option value="">None</option>
                @foreach ($departments as $department)
                    <option value="{{ $department->id }}" @selected((string) old('department_id', $doctor->department_id) === (string) $department->id)>{{ $department->name }}</option>
                @endforeach
            </select>
            @error('department_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
    @endif
    <div class="col-md-4 d-flex align-items-end">
        <div class="form-check">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" class="form-check-input" id="is_active" name="is_active" value="1"
                   @checked(old('is_active', $doctor->is_active ?? true))>
            <label class="form-check-label" for="is_active">Active (can sign in and take appointments)</label>
        </div>
    </div>
</div>
