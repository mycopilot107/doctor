@extends('layouts.clinic')

@section('title', 'Edit prescription')

@section('content')
    <h2 class="h4 mb-3">
        Edit draft {{ $prescription->prescription_no }}
        <span class="badge text-bg-{{ $prescription->statusBadgeClass() }}">{{ $prescription->statusLabel() }}</span>
    </h2>

    <form method="POST" action="{{ route('clinic.prescriptions.update', $prescription) }}" class="card border-0 shadow-sm">
        @csrf @method('PUT')

        <div class="card-body">
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label class="form-label">Patient</label>
                    <input type="text" class="form-control" value="{{ $prescription->patient?->name }} ({{ $prescription->patient?->uhid }})" disabled>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Doctor</label>
                    <input type="text" class="form-control" value="{{ $doctor->name }}" disabled>
                </div>
            </div>

            @include('clinic.prescriptions._form')

            <hr class="my-4">
            @include('clinic.prescriptions._confirm')
        </div>

        <div class="card-footer bg-white d-flex flex-wrap gap-2">
            <button type="submit" name="action" value="draft" class="btn btn-outline-primary">Save draft</button>
            <button type="submit" name="action" value="finalize" class="btn btn-primary">Save &amp; finalize</button>
            <a href="{{ route('clinic.prescriptions.show', $prescription) }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
