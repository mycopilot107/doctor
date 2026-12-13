@extends('layouts.superadmin')

@section('title', 'Payments')

@section('content')
    <form method="GET" class="row g-2 mb-3">
        <div class="col-sm-6 col-md-3">
            <input type="search" name="q" value="{{ $filters['search'] }}" class="form-control" placeholder="Txn no, Razorpay id">
        </div>
        <div class="col-sm-6 col-md-2">
            <select name="status" class="form-select" aria-label="Status">
                <option value="">All statuses</option>
                @foreach ($statuses as $s)
                    <option value="{{ $s }}" @selected($filters['status'] === $s)>{{ ucfirst($s) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-6 col-md-3">
            <select name="clinic_id" class="form-select" aria-label="Clinic">
                <option value="">All clinics</option>
                @foreach ($clinics as $clinic)
                    <option value="{{ $clinic->id }}" @selected((string) $filters['clinicId'] === (string) $clinic->id)>{{ $clinic->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <input type="date" name="from" value="{{ $filters['from'] }}" class="form-control" aria-label="From date">
        </div>
        <div class="col-6 col-md-2">
            <input type="date" name="to" value="{{ $filters['to'] }}" class="form-control" aria-label="To date">
        </div>
        <div class="col-auto d-flex gap-2">
            <button class="btn btn-outline-secondary">Filter</button>
            <a href="{{ route('superadmin.payments.index') }}" class="btn btn-link text-secondary">Reset</a>
        </div>
    </form>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Transaction</th>
                        <th>Clinic</th>
                        <th>Plan</th>
                        <th class="text-end">Amount</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($payments as $payment)
                        <tr>
                            <td>{{ $payment->id }}</td>
                            <td>
                                <div>{{ $payment->transaction_no ?: '-' }}</div>
                                <div class="small text-secondary">{{ $payment->razorpay_payment_id }}</div>
                            </td>
                            <td>{{ $payment->clinic?->name }}</td>
                            <td>{{ $payment->subscription?->plan?->name ?: '-' }}</td>
                            <td class="text-end">{{ $payment->currency }} {{ number_format($payment->amount, 2) }}</td>
                            <td><span class="badge text-bg-{{ $payment->statusBadgeClass() }}">{{ ucfirst($payment->status) }}</span></td>
                            <td>{{ ($payment->paid_at ?? $payment->created_at)?->format('d M Y') }}</td>
                            <td class="text-end">
                                <a href="{{ route('superadmin.payments.show', $payment->id) }}" class="btn btn-outline-secondary btn-sm">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-secondary py-4">No payments found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $payments->links() }}</div>
@endsection
