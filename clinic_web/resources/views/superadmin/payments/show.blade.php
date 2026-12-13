@extends('layouts.superadmin')

@section('title', 'Payment #'.$payment->id)

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <span class="badge text-bg-{{ $payment->statusBadgeClass() }} fs-6">{{ ucfirst($payment->status) }}</span>
        <a href="{{ route('superadmin.payments.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold">Transaction</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Transaction no</dt><dd class="col-sm-8">{{ $payment->transaction_no ?: '-' }}</dd>
                        <dt class="col-sm-4">Clinic</dt>
                        <dd class="col-sm-8">
                            @if ($payment->clinic)
                                <a href="{{ route('superadmin.clinics.show', $payment->clinic) }}">{{ $payment->clinic->name }}</a>
                            @else
                                -
                            @endif
                        </dd>
                        <dt class="col-sm-4">Plan</dt><dd class="col-sm-8">{{ $payment->subscription?->plan?->name ?: '-' }}</dd>
                        <dt class="col-sm-4">Amount</dt><dd class="col-sm-8">{{ $payment->currency }} {{ number_format($payment->amount, 2) }}</dd>
                        <dt class="col-sm-4">Gateway</dt><dd class="col-sm-8">{{ ucfirst($payment->gateway) }}</dd>
                        <dt class="col-sm-4">Razorpay payment</dt><dd class="col-sm-8">{{ $payment->razorpay_payment_id ?: '-' }}</dd>
                        <dt class="col-sm-4">Razorpay order</dt><dd class="col-sm-8">{{ $payment->razorpay_order_id ?: '-' }}</dd>
                        <dt class="col-sm-4">Created</dt><dd class="col-sm-8">{{ $payment->created_at?->format('d M Y, H:i') }}</dd>
                        <dt class="col-sm-4">Paid at</dt><dd class="col-sm-8">{{ $payment->paid_at?->format('d M Y, H:i') ?? '-' }}</dd>
                        @if ($payment->failure_reason)
                            <dt class="col-sm-4">Failure reason</dt><dd class="col-sm-8">{{ $payment->failure_reason }}</dd>
                        @endif
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            @if ($payment->isPaid())
                <div class="card border-0 shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold">Refund</div>
                    <form method="POST" action="{{ route('superadmin.payments.refund', $payment->id) }}" class="card-body"
                          onsubmit="return confirm('Mark this transaction as refunded?')">
                        @csrf
                        <label for="note" class="form-label">Note <span class="text-secondary small">(optional)</span></label>
                        <textarea id="note" name="note" rows="3" class="form-control @error('note') is-invalid @enderror">{{ old('note') }}</textarea>
                        @error('note') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <button class="btn btn-outline-danger mt-3">Mark as refunded</button>
                        <div class="form-text mt-2">This only updates the record; issue the actual refund in Razorpay.</div>
                    </form>
                </div>
            @endif

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold">Meta</div>
                <div class="card-body">
                    @if (! empty($payment->meta))
                        <pre class="small mb-0">{{ json_encode($payment->meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                    @else
                        <span class="text-secondary">No meta data.</span>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
