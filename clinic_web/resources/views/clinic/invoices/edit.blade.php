@extends('layouts.clinic')

@section('title', 'Edit '.$invoice->invoice_no)

@section('content')
    <h2 class="h4 mb-3">Edit invoice <span class="text-secondary">{{ $invoice->invoice_no }}</span></h2>

    @php
        $items = old('items', $invoice->items->map(fn ($item) => [
            'description' => $item->description,
            'qty' => $item->qty,
            'amount' => $item->amount,
        ])->all());
    @endphp

    <form method="POST" action="{{ route('clinic.invoices.update', $invoice) }}" class="card border-0 shadow-sm">
        @csrf
        @method('PUT')
        <div class="card-body">
            <div class="mb-3">Patient: <strong>{{ $invoice->patient?->name }}</strong></div>

            <div class="row g-3 mb-4">
                @include('clinic.invoices._totals_fields', ['discount' => $invoice->discount, 'taxPercent' => $invoice->tax_percent])
            </div>

            @include('clinic.invoices._items', ['items' => $items, 'consultationFee' => $consultationFee])

            <div class="mt-4">
                <label for="notes" class="form-label">Notes</label>
                <textarea id="notes" name="notes" rows="2" class="form-control">{{ old('notes', $invoice->notes) }}</textarea>
            </div>
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary">Save changes</button>
            <a href="{{ route('clinic.invoices.show', $invoice) }}" class="btn btn-outline-secondary">Back</a>
        </div>
    </form>
@endsection
