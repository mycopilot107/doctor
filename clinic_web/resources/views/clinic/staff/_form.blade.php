@php($editing = $member->exists)

<div class="row g-3">
    <div class="col-md-6">
        <label for="name" class="form-label">Name</label>
        <input type="text" id="name" name="name" value="{{ old('name', $member->name) }}"
               class="form-control @error('name') is-invalid @enderror" required>
        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="role" class="form-label">Role</label>
        <select id="role" name="role" class="form-select @error('role') is-invalid @enderror" required>
            @foreach ($roles as $r)
                <option value="{{ $r->value }}" @selected(old('role', $member->role?->value) === $r->value)>{{ $r->label() }}</option>
            @endforeach
        </select>
        @error('role') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="email" class="form-label">Email</label>
        <input type="email" id="email" name="email" value="{{ old('email', $member->email) }}"
               class="form-control @error('email') is-invalid @enderror" required>
        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label for="mobile" class="form-label">Mobile</label>
        <input type="text" id="mobile" name="mobile" value="{{ old('mobile', $member->mobile) }}"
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
    <div class="col-md-6 d-flex align-items-end">
        <div class="form-check">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" class="form-check-input" id="is_active" name="is_active" value="1"
                   @checked(old('is_active', $member->is_active))>
            <label class="form-check-label" for="is_active">Active (can sign in)</label>
        </div>
    </div>
</div>

@if ($editing && isset($permissions))
    <div class="mt-4">
        <h2 class="h6 text-secondary text-uppercase">Permissions granted by the {{ $member->role->label() }} role</h2>
        <p class="small text-secondary mb-2">Read-only. Permissions come from the role.</p>
        <div class="row g-3">
            @forelse ($permissions as $group => $items)
                <div class="col-md-4">
                    <div class="fw-semibold small text-capitalize mb-1">{{ $group }}</div>
                    <ul class="list-unstyled small mb-0">
                        @foreach ($items as $permission)
                            <li><span class="text-success">&#10003;</span> {{ $permission->label }}</li>
                        @endforeach
                    </ul>
                </div>
            @empty
                <div class="col-12 text-secondary small">This role has no permissions assigned.</div>
            @endforelse
        </div>
    </div>
@endif
