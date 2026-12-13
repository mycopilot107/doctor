@extends('layouts.clinic')

@section('title', 'Amend prescription')

@section('content')
    <h2 class="h4 mb-1">Amend {{ $prescription->prescription_no }}</h2>
    <p class="text-secondary small mb-3">
        The original stays on record and is marked as amended. A new prescription is issued and linked to it.
    </p>

    <form method="POST" action="{{ route('clinic.prescriptions.amend.store', $prescription) }}" class="card border-0 shadow-sm">
        @csrf

        <div class="card-body">
            <div class="mb-4 small text-secondary">
                Patient: <strong>{{ $prescription->patient?->name }}</strong> ({{ $prescription->patient?->uhid }})
            </div>

            @include('clinic.prescriptions._form')

            <hr class="my-4">
            <div class="mb-3">
                <label for="amendment_reason" class="form-label">Reason for amendment</label>
                <textarea id="amendment_reason" name="amendment_reason" rows="2" required
                          class="form-control @error('amendment_reason') is-invalid @enderror">{{ old('amendment_reason') }}</textarea>
                @error('amendment_reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            @include('clinic.prescriptions._confirm', ['hint' => '(Required.)'])
        </div>

        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary">Issue amended prescription</button>
            <a href="{{ route('clinic.prescriptions.show', $prescription) }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
