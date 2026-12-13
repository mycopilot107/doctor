@extends('layouts.clinic')

@section('title', 'New invoice')

@section('content')
    <h2 class="h4 mb-3">New invoice</h2>

    <form method="POST" action="{{ route('clinic.invoices.store') }}" class="card border-0 shadow-sm">
        @csrf
        <div class="card-body">
            <div class="row g-3 mb-4">
                @if ($appointment)
                    <input type="hidden" name="appointment_id" value="{{ $appointment->id }}">
                    <div class="col-12">
                        Billing visit <strong>#{{ $appointment->token_number }}</strong>
                        on {{ $appointment->appointment_date->format('d M Y') }} for
                        <strong>{{ $appointment->patient?->name }}</strong> ({{ $appointment->patient?->uhid }})
                    </div>
                @else
                    <div class="col-md-6">
                        <label for="patient_id" class="form-label">Patient</label>
                        <select id="patient_id" name="patient_id" class="form-select @error('patient_id') is-invalid @enderror" required>
                            <option value="">Select patient</option>
                            @foreach ($patients as $p)
                                <option value="{{ $p->id }}" @selected((string) old('patient_id', $invoice->patient_id) === (string) $p->id)>
                                    {{ $p->name }} — {{ $p->uhid }} ({{ $p->mobile }})
                                </option>
                            @endforeach
                        </select>
                        @error('patient_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                @endif
                @include('clinic.invoices._totals_fields', ['discount' => 0, 'taxPercent' => $defaultTaxPercent])
                <div class="col-md-3">
                    <label for="status" class="form-label">Save as</label>
                    <select id="status" name="status" class="form-select">
                        <option value="unpaid" @selected(old('status', 'unpaid') === 'unpaid')>Unpaid (issued)</option>
                        <option value="draft" @selected(old('status') === 'draft')>Draft</option>
                    </select>
                </div>
            </div>

            @include('clinic.invoices._items', [
                'items' => old('items', [['description' => '', 'qty' => 1, 'amount' => '']]),
                'consultationFee' => $consultationFee,
            ])

            <div class="mt-4">
                <label for="notes" class="form-label">Notes</label>
                <textarea id="notes" name="notes" rows="2" class="form-control @error('notes') is-invalid @enderror">{{ old('notes') }}</textarea>
                @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary">Create invoice</button>
            <a href="{{ route('clinic.invoices.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
@endsection
