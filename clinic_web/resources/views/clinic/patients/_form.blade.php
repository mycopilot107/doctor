<div class="row g-3">
    @if ($patient->exists)
        <div class="col-12">
            <span class="text-secondary small">UHID</span> <code>{{ $patient->uhid }}</code>
        </div>
    @endif

    <div class="col-12"><h2 class="h6 text-secondary text-uppercase mb-0">Personal details</h2></div>
    <div class="col-md-6">
        <label for="name" class="form-label">Full name</label>
        <input type="text" id="name" name="name" value="{{ old('name', $patient->name) }}"
               class="form-control @error('name') is-invalid @enderror" required>
        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="mobile" class="form-label">Mobile</label>
        <input type="text" id="mobile" name="mobile" value="{{ old('mobile', $patient->mobile) }}"
               class="form-control @error('mobile') is-invalid @enderror" required>
        @error('mobile') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-3">
        <label for="email" class="form-label">Email</label>
        <input type="email" id="email" name="email" value="{{ old('email', $patient->email) }}"
               class="form-control @error('email') is-invalid @enderror">
        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-3">
        <label for="dob" class="form-label">Date of birth</label>
        <input type="date" id="dob" name="dob" max="{{ today()->toDateString() }}"
               value="{{ old('dob', $patient->dob?->toDateString()) }}"
               class="form-control @error('dob') is-invalid @enderror">
        @error('dob') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-3">
        <label for="gender" class="form-label">Gender</label>
        <select id="gender" name="gender" class="form-select @error('gender') is-invalid @enderror">
            <option value="">-</option>
            @foreach (\App\Models\Patient::GENDERS as $g)
                <option value="{{ $g }}" @selected(old('gender', $patient->gender) === $g)>{{ ucfirst($g) }}</option>
            @endforeach
        </select>
        @error('gender') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-3">
        <label for="blood_group" class="form-label">Blood group</label>
        <select id="blood_group" name="blood_group" class="form-select @error('blood_group') is-invalid @enderror">
            <option value="">-</option>
            @foreach (\App\Models\Patient::BLOOD_GROUPS as $group)
                <option value="{{ $group }}" @selected(old('blood_group', $patient->blood_group) === $group)>{{ $group }}</option>
            @endforeach
        </select>
        @error('blood_group') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-12">
        <label for="address" class="form-label">Address</label>
        <textarea id="address" name="address" rows="2"
                  class="form-control @error('address') is-invalid @enderror">{{ old('address', $patient->address) }}</textarea>
        @error('address') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="col-12 mt-4"><h2 class="h6 text-secondary text-uppercase mb-0">Emergency contact</h2></div>
    <div class="col-md-6">
        <label for="emergency_contact_name" class="form-label">Contact name</label>
        <input type="text" id="emergency_contact_name" name="emergency_contact_name"
               value="{{ old('emergency_contact_name', $patient->emergency_contact_name) }}"
               class="form-control @error('emergency_contact_name') is-invalid @enderror">
        @error('emergency_contact_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="emergency_contact_mobile" class="form-label">Contact mobile</label>
        <input type="text" id="emergency_contact_mobile" name="emergency_contact_mobile"
               value="{{ old('emergency_contact_mobile', $patient->emergency_contact_mobile) }}"
               class="form-control @error('emergency_contact_mobile') is-invalid @enderror">
        @error('emergency_contact_mobile') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="col-12 mt-4"><h2 class="h6 text-secondary text-uppercase mb-0">ID proof &amp; notes</h2></div>
    <div class="col-md-4">
        <label for="id_proof_type" class="form-label">ID proof type</label>
        <select id="id_proof_type" name="id_proof_type" class="form-select @error('id_proof_type') is-invalid @enderror">
            <option value="">-</option>
            @foreach (\App\Models\Patient::ID_PROOF_TYPES as $value => $label)
                <option value="{{ $value }}" @selected(old('id_proof_type', $patient->id_proof_type) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('id_proof_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-8">
        <label for="id_proof_number" class="form-label">ID proof number</label>
        <input type="text" id="id_proof_number" name="id_proof_number"
               value="{{ old('id_proof_number', $patient->id_proof_number) }}"
               class="form-control @error('id_proof_number') is-invalid @enderror">
        @error('id_proof_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-12">
        <label for="notes" class="form-label">Notes</label>
        <textarea id="notes" name="notes" rows="2"
                  class="form-control @error('notes') is-invalid @enderror">{{ old('notes', $patient->notes) }}</textarea>
        @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    @if (! $patient->exists && auth()->user()->hasPermission('consent.manage'))
        <div class="col-12">
            <div class="form-check">
                <input type="hidden" name="whatsapp_consent" value="0">
                <input type="checkbox" class="form-check-input" id="whatsapp_consent" name="whatsapp_consent" value="1" @checked(old('whatsapp_consent'))>
                <label class="form-check-label" for="whatsapp_consent">
                    Patient agrees to receive appointment, follow-up and receipt messages on WhatsApp
                </label>
                <div class="form-text">Tick only if the patient has agreed. Messages never include diagnosis or prescription details.</div>
            </div>
        </div>
    @endif
</div>
