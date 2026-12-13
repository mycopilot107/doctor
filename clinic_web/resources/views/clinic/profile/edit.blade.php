@extends('layouts.clinic')

@section('title', 'Clinic profile')

@section('content')
    <h2 class="h4 mb-3">Clinic profile</h2>

    <form method="POST" action="{{ route('clinic.profile.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white fw-semibold">Details</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="name" class="form-label">Clinic name</label>
                        <input type="text" id="name" name="name" value="{{ old('name', $clinic->name) }}"
                               class="form-control @error('name') is-invalid @enderror" required>
                        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="logo" class="form-label">Logo</label>
                        <div class="d-flex align-items-center gap-3">
                            @if ($clinic->logoUrl())
                                <img src="{{ $clinic->logoUrl() }}" alt="Current logo" style="max-height: 3rem; width: auto;">
                            @endif
                            <input type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/webp"
                                   class="form-control @error('logo') is-invalid @enderror">
                        </div>
                        @error('logo') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                        @if ($clinic->logo_path)
                            <div class="form-check mt-2">
                                <input type="checkbox" class="form-check-input" id="remove_logo" name="remove_logo" value="1">
                                <label class="form-check-label" for="remove_logo">Remove current logo</label>
                            </div>
                        @endif
                    </div>
                    <div class="col-12">
                        <label for="address" class="form-label">Address</label>
                        <textarea id="address" name="address" rows="2"
                                  class="form-control @error('address') is-invalid @enderror">{{ old('address', $clinic->address) }}</textarea>
                        @error('address') <div class="invalid-feedback">{{ $message }}</div> @enderror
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
                        <label for="website" class="form-label">Website</label>
                        <input type="url" id="website" name="website" value="{{ old('website', $clinic->website) }}"
                               class="form-control @error('website') is-invalid @enderror" placeholder="https://">
                        @error('website') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white fw-semibold">Billing defaults</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="default_consultation_fee" class="form-label">Default consultation fee (₹)</label>
                        <input type="number" min="0" step="0.01" id="default_consultation_fee" name="default_consultation_fee"
                               value="{{ old('default_consultation_fee', $clinic->default_consultation_fee) }}"
                               class="form-control @error('default_consultation_fee') is-invalid @enderror">
                        @error('default_consultation_fee') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4">
                        <label for="gstin" class="form-label">GSTIN</label>
                        <input type="text" id="gstin" name="gstin" maxlength="15" value="{{ old('gstin', $clinic->gstin) }}"
                               class="form-control text-uppercase @error('gstin') is-invalid @enderror">
                        @error('gstin') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <div class="form-check form-switch">
                            <input type="hidden" name="gst_enabled" value="0">
                            <input type="checkbox" class="form-check-input" role="switch" id="gst_enabled" name="gst_enabled" value="1"
                                   @checked(old('gst_enabled', $clinic->gst_enabled))>
                            <label class="form-check-label" for="gst_enabled">Charge GST</label>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <label for="gst_percent" class="form-label">GST %</label>
                        <input type="number" min="0" max="100" step="0.01" id="gst_percent" name="gst_percent"
                               value="{{ old('gst_percent', $clinic->gst_percent) }}"
                               class="form-control @error('gst_percent') is-invalid @enderror">
                        @error('gst_percent') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white fw-semibold">Clinic timings</div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light"><tr><th>Day</th><th>Closed</th><th>Opens</th><th>Closes</th></tr></thead>
                    <tbody>
                        @foreach ($weekdays as $key => $label)
                            @php
                                $timing = $clinic->timings[$key] ?? [];
                                $closed = (bool) old("timings.$key.closed", $timing['closed'] ?? false);
                            @endphp
                            <tr>
                                <td class="fw-semibold">{{ $label }}</td>
                                <td>
                                    <input type="hidden" name="timings[{{ $key }}][closed]" value="0">
                                    <input type="checkbox" class="form-check-input" name="timings[{{ $key }}][closed]" value="1"
                                           aria-label="{{ $label }} closed" @checked($closed)>
                                </td>
                                <td>
                                    <input type="time" name="timings[{{ $key }}][open]" aria-label="{{ $label }} opens"
                                           value="{{ old("timings.$key.open", $timing['open'] ?? '09:00') }}"
                                           class="form-control form-control-sm @error("timings.$key.open") is-invalid @enderror">
                                </td>
                                <td>
                                    <input type="time" name="timings[{{ $key }}][close]" aria-label="{{ $label }} closes"
                                           value="{{ old("timings.$key.close", $timing['close'] ?? '17:00') }}"
                                           class="form-control form-control-sm @error("timings.$key.close") is-invalid @enderror">
                                    @error("timings.$key.close") <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="d-flex gap-2">
            <button class="btn btn-primary">Save profile</button>
            <a href="{{ route('clinic.holidays.index') }}" class="btn btn-outline-secondary">Manage holidays</a>
        </div>
    </form>
@endsection
