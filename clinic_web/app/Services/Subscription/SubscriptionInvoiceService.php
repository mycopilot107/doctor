<?php

namespace App\Services\Subscription;

use App\Enums\BillingCycle;
use App\Models\Clinic;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Support\Facades\DB;

/**
 * Issues and renders the tax invoice for a paid subscription period.
 *
 * Runs from the webhook and queue contexts, so queries skip the tenant scope.
 */
class SubscriptionInvoiceService
{
    public function __construct(private readonly BillingSettings $settings) {}

    /**
     * Issue the invoice for a paid transaction. Idempotent: a transaction
     * only ever gets one invoice.
     */
    public function issueFor(SubscriptionPayment $payment, Subscription $subscription): SubscriptionInvoice
    {
        return DB::transaction(function () use ($payment, $subscription): SubscriptionInvoice {
            $existing = SubscriptionInvoice::withoutGlobalScopes()
                ->where('transaction_id', $payment->id)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $subscription->loadMissing('plan');
            $clinic = Clinic::query()->findOrFail($subscription->clinic_id);
            $meta = $payment->meta ?? [];

            $total = round((float) $payment->amount, 2);
            $tax = round((float) ($meta['tax'] ?? 0), 2);
            $credit = round((float) ($meta['credit'] ?? 0), 2);
            $subtotal = round((float) ($meta['subtotal'] ?? ($total - $tax + $credit)), 2);
            $cycle = BillingCycle::tryFrom((string) $subscription->billing_cycle) ?? BillingCycle::Monthly;
            $planName = $subscription->plan?->name ?? (string) ($meta['plan_name'] ?? 'Subscription');

            $invoice = SubscriptionInvoice::withoutGlobalScopes()->create([
                'clinic_id' => $subscription->clinic_id,
                'subscription_id' => $subscription->id,
                'transaction_id' => $payment->id,
                'invoice_no' => 'PENDING-'.$payment->id,
                'plan_name' => $planName,
                'billing_cycle' => $cycle->value,
                'description' => "{$planName} plan - {$cycle->label()} subscription",
                'period_start' => $subscription->starts_at?->toDateString(),
                'period_end' => $subscription->ends_at?->toDateString(),
                'subtotal' => $subtotal,
                'credit' => $credit,
                'tax_percent' => (float) ($meta['tax_percent'] ?? 0),
                'tax' => $tax,
                'total' => $total,
                'currency' => $payment->currency ?: 'INR',
                'seller' => $this->settings->seller(),
                'buyer' => [
                    'name' => $clinic->name,
                    'gstin' => $clinic->gstin,
                    'address' => $clinic->address,
                    'email' => $clinic->email,
                ],
                'issued_at' => now(),
            ]);

            // Numbered from the row id so the series is gapless and unique.
            $invoice->forceFill([
                'invoice_no' => sprintf('%s-%s-%06d', $this->settings->invoicePrefix(), now()->format('Y'), $invoice->id),
            ])->save();

            return $invoice;
        });
    }

    public function renderPdf(SubscriptionInvoice $invoice): DomPdf
    {
        return Pdf::loadView('clinic.subscription.invoice-pdf', ['invoice' => $invoice])->setPaper('a4');
    }
}
