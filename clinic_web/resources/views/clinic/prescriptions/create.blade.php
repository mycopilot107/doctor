@extends('layouts.clinic')

@section('title', 'New prescription')

@section('content')
    <h2 class="h4 mb-3">New prescription</h2>

    <form method="POST" action="{{ route('clinic.prescriptions.store') }}" class="card border-0 shadow-sm">
        @csrf

        <div class="card-body">
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label for="patient_id" class="form-label">Patient</label>
                    @if ($consultation)
                        <input type="hidden" name="consultation_id" value="{{ $consultation->id }}">
                        <input type="text" class="form-control" value="{{ $consultation->patient?->name }} ({{ $consultation->patient?->uhid }})" disabled>
                        <div class="form-text">
                            From consultation of {{ $consultation->created_at->format('d M Y') }}. No consultation content is copied; enter the prescription yourself.
                        </div>
                    @else
                        <select id="patient_id" name="patient_id" class="form-select @error('patient_id') is-invalid @enderror" required>
                            <option value="">Select patient</option>
                            @foreach ($patients as $patient)
                                <option value="{{ $patient->id }}" @selected((string) old('patient_id', $prescription->patient_id) === (string) $patient->id)>
                                    {{ $patient->name }} ({{ $patient->uhid }}) · {{ $patient->mobile }}
                                </option>
                            @endforeach
                        </select>
                        @error('patient_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    @endif
                </div>
                <div class="col-md-6">
                    <label class="form-label">Doctor</label>
                    <input type="text" class="form-control" value="{{ $doctor->name }}" disabled>
                    <div class="form-text">Prescriptions are written under your name.</div>
                </div>
            </div>

            @include('clinic.prescriptions._form')

            <hr class="my-4">
            @include('clinic.prescriptions._confirm')
        </div>

        <div class="card-footer bg-white d-flex flex-wrap gap-2">
            <button type="submit" name="action" value="draft" class="btn btn-outline-primary">Save draft</button>
            <button type="submit" name="action" value="finalize" class="btn btn-primary">Save &amp; finalize</button>
            <a href="{{ route('clinic.prescriptions.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
