<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\RefundPaymentRequest;
use App\Models\Clinic;
use App\Models\SubscriptionPayment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $status = $request->query('status');
        $clinicId = $request->query('clinic_id');
        $from = $request->query('from');
        $to = $request->query('to');

        $payments = SubscriptionPayment::withoutGlobalScopes()
            ->with(['clinic', 'subscription.plan'])
            ->when(in_array($status, SubscriptionPayment::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when(filled($clinicId), fn ($query) => $query->where('clinic_id', $clinicId))
            ->when(filled($from), fn ($query) => $query->whereDateFrom('created_at', $from))
            ->when(filled($to), fn ($query) => $query->whereDateTo('created_at', $to))
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(fn ($inner) => $inner
                    ->where('transaction_no', 'like', $like)
                    ->orWhere('razorpay_payment_id', 'like', $like)
                    ->orWhere('razorpay_order_id', 'like', $like));
            })
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('superadmin.payments.index', [
            'payments' => $payments,
            'statuses' => SubscriptionPayment::STATUSES,
            'clinics' => Clinic::orderBy('name')->get(['id', 'name']),
            'filters' => compact('search', 'status', 'clinicId', 'from', 'to'),
        ]);
    }

    public function show(int $payment): View
    {
        return view('superadmin.payments.show', [
            'payment' => SubscriptionPayment::withoutGlobalScopes()
                ->with(['clinic', 'subscription.plan'])
                ->findOrFail($payment),
        ]);
    }

    public function markRefunded(RefundPaymentRequest $request, int $payment): RedirectResponse
    {
        $transaction = SubscriptionPayment::withoutGlobalScopes()->findOrFail($payment);

        if (! $transaction->isPaid()) {
            return back()->withErrors(['payment' => 'Only paid transactions can be refunded.']);
        }

        $transaction->forceFill([
            'status' => SubscriptionPayment::STATUS_REFUNDED,
            'meta' => array_merge($transaction->meta ?? [], [
                'refund_note' => $request->validated('note'),
                'refunded_by' => $request->user()->id,
                'refunded_at' => now()->toIso8601String(),
            ]),
        ])->save();

        return redirect()
            ->route('superadmin.payments.show', $transaction->id)
            ->with('status', 'Transaction marked as refunded.');
    }
}
