@extends('layouts.clinic')

@section('title', 'Billing')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h2 class="h4 mb-0">Invoices</h2>
        @can('create', \App\Models\Invoice::class)
            <a href="{{ route('clinic.invoices.create') }}" class="btn btn-primary btn-sm">New invoice</a>
        @endcan
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <a href="{{ route('clinic.invoices.index') }}" class="btn btn-sm {{ $outstanding ? 'btn-outline-secondary' : 'btn-secondary' }}">All invoices</a>
        <a href="{{ route('clinic.invoices.index', ['outstanding' => 1]) }}" class="btn btn-sm {{ $outstanding ? 'btn-warning' : 'btn-outline-warning' }}">
            Outstanding · ₹{{ number_format($outstandingTotal, 2) }}
        </a>
    </div>

    <form method="GET" class="row g-2 mb-3">
        @if ($outstanding)
            <input type="hidden" name="outstanding" value="1">
        @endif
        <div class="col-sm-5 col-md-3">
            <input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="Invoice no, patient name or mobile" aria-label="Search">
        </div>
        @unless ($outstanding)
            <div class="col-sm-4 col-md-2">
                <select name="status" class="form-select" aria-label="Status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s->value }}" @selected($status === $s->value)>{{ $s->label() }}</option>
                    @endforeach
                </select>
            </div>
        @endunless
        <div class="col-sm-4 col-md-2"><input type="date" name="from" value="{{ $from }}" class="form-control" aria-label="From date"></div>
        <div class="col-sm-4 col-md-2"><input type="date" name="to" value="{{ $to }}" class="form-control" aria-label="To date"></div>
        <div class="col-auto"><button class="btn btn-outline-secondary">Filter</button></div>
    </form>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Invoice</th><th>Date</th><th>Patient</th><th class="text-end">Total</th><th class="text-end">Balance</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($invoices as $invoice)
                        <tr>
                            <td class="fw-semibold">
                                {{ $invoice->invoice_no }}
                                @if ($invoice->receipt_no)
                                    <div class="small text-secondary">{{ $invoice->receipt_no }}</div>
                                @endif
                            </td>
                            <td>{{ $invoice->created_at->format('d M Y') }}</td>
                            <td>{{ $invoice->patient?->name }}</td>
                            <td class="text-end">₹{{ number_format($invoice->total, 2) }}</td>
                            <td class="text-end">₹{{ number_format($invoice->balance_due, 2) }}</td>
                            <td><span class="badge text-bg-{{ $invoice->status->badgeClass() }}">{{ $invoice->status->label() }}</span></td>
                            <td class="text-end">
                                <a href="{{ route('clinic.invoices.show', $invoice) }}" class="btn btn-outline-secondary btn-sm">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-secondary py-4">No invoices found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $invoices->links() }}</div>
@endsection
