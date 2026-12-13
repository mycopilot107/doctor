@extends('layouts.clinic')

@section('title', $invoice->invoice_no)

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2 d-print-none">
        <h2 class="h4 mb-0">
            Invoice {{ $invoice->invoice_no }}
            <span class="badge text-bg-{{ $invoice->status->badgeClass() }}">{{ $invoice->status->label() }}</span>
        </h2>
        <div class="d-flex flex-wrap gap-2">
            @can('update', $invoice)
                <a href="{{ route('clinic.invoices.edit', $invoice) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                @if ($invoice->status === \App\Enums\InvoiceStatus::Draft)
                    <form method="POST" action="{{ route('clinic.invoices.issue', $invoice) }}">
                        @csrf @method('PATCH')
                        <button class="btn btn-outline-primary btn-sm">Issue</button>
                    </form>
                @endif
            @endcan
            @can('cancel', $invoice)
                <form method="POST" action="{{ route('clinic.invoices.cancel', $invoice) }}"
                      data-confirm="Cancel this invoice? This cannot be undone." data-confirm-title="Cancel invoice" data-confirm-button="Cancel invoice">
                    @csrf @method('PATCH')
                    <button class="btn btn-outline-danger btn-sm">Cancel invoice</button>
                </form>
            @endcan
            <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
                Print {{ $invoice->receipt_no ? 'receipt' : 'invoice' }}
            </button>
        </div>
    </div>

    {{-- Printable receipt / invoice --}}
    <div class="card border-0 shadow-sm mb-4" id="receipt">
        <div class="card-body border-bottom">
            <div class="d-flex justify-content-between align-items-start gap-3">
                <div class="d-flex align-items-start gap-3">
                    @if ($clinic->logoUrl())
                        <img src="{{ $clinic->logoUrl() }}" alt="{{ $clinic->name }} logo" style="max-height: 4rem; width: auto;">
                    @endif
                    <div>
                        <div class="h5 mb-1">{{ $clinic->name }}</div>
                        <div class="small text-secondary">
                            {!! nl2br(e($clinic->address ?? '')) !!}
                            @if ($clinic->phone) <div>Tel: {{ $clinic->phone }}</div> @endif
                            @if ($clinic->gstin) <div>GSTIN: {{ $clinic->gstin }}</div> @endif
                        </div>
                    </div>
                </div>
                <div class="text-end">
                    <div class="h5 mb-1">{{ $invoice->receipt_no ? 'Payment Receipt' : 'Invoice' }}</div>
                    @if ($invoice->receipt_no)
                        <div class="fw-semibold">{{ $invoice->receipt_no }}</div>
                    @endif
                    <div class="small text-secondary">Invoice {{ $invoice->invoice_no }}</div>
                    <div class="small text-secondary">{{ $invoice->created_at->format('d M Y') }}</div>
                </div>
            </div>
        </div>

        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <div class="text-secondary small">Patient</div>
                    <div class="fw-semibold">{{ $invoice->patient?->name }}</div>
                    <div class="small">{{ $invoice->patient?->uhid }} · {{ $invoice->patient?->mobile }}</div>
                </div>
                <div class="col-md-6 text-md-end">
                    @if ($invoice->appointment?->doctor)
                        <div class="text-secondary small">Doctor</div>
                        <div>Dr. {{ $invoice->appointment->doctor->name }}</div>
                    @endif
                    @if ($invoice->paid_at)
                        <div class="small text-success mt-1">
                            Paid {{ $invoice->paid_at->format('d M Y H:i') }}
                            via {{ \App\Models\Invoice::PAYMENT_METHODS[$invoice->payment_method] ?? $invoice->payment_method }}
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Description</th><th class="text-end">Qty</th><th class="text-end">Unit price</th><th class="text-end">Amount</th></tr>
                </thead>
                <tbody>
                    @foreach ($invoice->items as $item)
                        <tr>
                            <td>{{ $item->description }}</td>
                            <td class="text-end">{{ $item->qty }}</td>
                            <td class="text-end">₹{{ number_format($item->amount, 2) }}</td>
                            <td class="text-end">₹{{ number_format($item->lineTotal(), 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr><td colspan="3" class="text-end">Subtotal</td><td class="text-end">₹{{ number_format($invoice->subtotal, 2) }}</td></tr>
                    @if ((float) $invoice->discount > 0)
                        <tr><td colspan="3" class="text-end">Discount</td><td class="text-end">- ₹{{ number_format($invoice->discount, 2) }}</td></tr>
                    @endif
                    <tr>
                        <td colspan="3" class="text-end">Tax @if ((float) $invoice->tax_percent > 0) ({{ rtrim(rtrim(number_format($invoice->tax_percent, 2), '0'), '.') }}%) @endif</td>
                        <td class="text-end">₹{{ number_format($invoice->tax, 2) }}</td>
                    </tr>
                    <tr class="fw-semibold"><td colspan="3" class="text-end">Total</td><td class="text-end">₹{{ number_format($invoice->total, 2) }}</td></tr>
                    <tr><td colspan="3" class="text-end">Amount paid</td><td class="text-end">₹{{ number_format($invoice->amount_paid, 2) }}</td></tr>
                    <tr class="fw-semibold"><td colspan="3" class="text-end">Balance due</td><td class="text-end">₹{{ number_format($invoice->balance_due, 2) }}</td></tr>
                </tfoot>
            </table>
        </div>

        @if ($invoice->notes)
            <div class="card-body border-top small">{!! nl2br(e($invoice->notes)) !!}</div>
        @endif

        @if ($invoice->payments->isNotEmpty())
            <div class="card-body border-top small">
                @foreach ($invoice->payments as $payment)
                    <div>
                        Payment {{ $payment->payment_no }} · ₹{{ number_format($payment->amount, 2) }}
                        via {{ $payment->paymentMethod?->name ?? (\App\Models\Invoice::PAYMENT_METHODS[$invoice->payment_method] ?? 'Other') }}
                        on {{ $payment->paid_at?->format('d M Y H:i') }}
                    </div>
                @endforeach
            </div>
        @endif

        <div class="card-body border-top text-center small text-secondary">Thank you. Wishing you good health.</div>
    </div>

    @if ($invoice->status->isEditable())
        @can('pay', $invoice)
            <form method="POST" action="{{ route('clinic.invoices.pay', $invoice) }}" class="card border-0 shadow-sm d-print-none">
                @csrf
                <div class="card-body row g-2 align-items-end">
                    <div class="col-md-4">
                        <label for="payment_method" class="form-label">Record payment</label>
                        <select id="payment_method" name="payment_method" class="form-select" required>
                            @foreach ($paymentMethods as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-auto">
                        <button class="btn btn-success">Mark as paid (₹{{ number_format($invoice->total, 2) }})</button>
                    </div>
                </div>
            </form>
        @endcan
    @endif
@endsection
