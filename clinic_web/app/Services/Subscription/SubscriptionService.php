<?php

namespace App\Services\Subscription;

use App\Enums\BillingCycle;
use App\Enums\ClinicStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Clinic;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Notifications\SubscriptionBillingNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Subscription lifecycle rules shared by the clinic checkout flow,
 * the Razorpay webhook and the Super Admin manual assignment.
 *
 * Queries bypass the tenant global scope on purpose: callers include the
 * webhook (no tenant context) and Super Admins acting across clinics.
 *
 * Each paid period is its own subscription row (a checkout creates a
 * "pending" row that is activated by a verified payment). Renewing the same
 * plan stacks the new period after the current one; switching plans starts
 * immediately and credits the unused time of the old plan.
 */
class SubscriptionService
{
    /**
     * Largest share of a new plan's price that unused-time credit can cover,
     * so a checkout never ends up free (Razorpay needs a positive amount).
     */
    private const MAX_CREDIT_RATIO = 0.9;

    public function __construct(
        private readonly BillingSettings $settings,
        private readonly SubscriptionInvoiceService $invoices,
        private readonly SubscriptionNotifier $notifier,
    ) {}

    /**
     * The clinic's latest non-pending subscription.
     */
    public function currentFor(Clinic|int $clinic): ?Subscription
    {
        $clinicId = $clinic instanceof Clinic ? $clinic->id : $clinic;

        return Subscription::withoutGlobalScopes()
            ->with('plan')
            ->where('clinic_id', $clinicId)
            ->where('status', '!=', SubscriptionStatus::Pending)
            ->latest('id')
            ->first();
    }

    public function hasAccess(Clinic|int $clinic): bool
    {
        return $this->currentFor($clinic)?->grantsAccess() ?? false;
    }

    /**
     * What a checkout for the plan and cycle costs the clinic right now.
     * All amounts are decided here on the server; the browser only ever
     * receives the resulting order.
     *
     * @return array{cycle: string, plan_price: float, credit: float, taxable: float, tax_percent: float, tax: float, total: float, is_renewal: bool}
     *
     * @throws ValidationException
     */
    public function quote(Clinic $clinic, Plan $plan, BillingCycle $cycle): array
    {
        $price = $plan->priceFor($cycle);

        if (! $plan->is_active || $price === null || $price <= 0) {
            throw ValidationException::withMessages([
                'plan_id' => ["{$plan->name} is not available for {$cycle->label()} billing."],
            ]);
        }

        $current = $this->currentFor($clinic);
        $isRenewal = $current !== null && $current->plan_id === $plan->id;
        $credit = $isRenewal ? 0.0 : min($this->unusedCredit($clinic), round($price * self::MAX_CREDIT_RATIO, 2));

        return ['cycle' => $cycle->value, 'plan_price' => $price, 'is_renewal' => $isRenewal] + $this->breakdown($price, $credit);
    }

    /**
     * Credit, GST and total for a plan price.
     *
     * @return array{credit: float, taxable: float, tax_percent: float, tax: float, total: float}
     */
    public function breakdown(float $price, float $credit = 0.0): array
    {
        $credit = round($credit, 2);
        $taxable = round(max(0, $price - $credit), 2);
        $taxPercent = $this->settings->gstPercent();
        $tax = round($taxable * $taxPercent / 100, 2);

        return [
            'credit' => $credit,
            'taxable' => $taxable,
            'tax_percent' => $taxPercent,
            'tax' => $tax,
            'total' => round($taxable + $tax, 2),
        ];
    }

    /**
     * Value of the paid time the clinic has not used yet, before tax.
     */
    public function unusedCredit(Clinic|int $clinic): float
    {
        $clinicId = $clinic instanceof Clinic ? $clinic->id : $clinic;

        $periods = Subscription::withoutGlobalScopes()
            ->where('clinic_id', $clinicId)
            ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Cancelled->value])
            ->where('ends_at', '>', now())
            ->whereNotNull('starts_at')
            ->get();

        $credit = 0.0;

        foreach ($periods as $period) {
            $paid = SubscriptionPayment::withoutGlobalScopes()
                ->where('subscription_id', $period->id)
                ->where('status', SubscriptionPayment::STATUS_PAID)
                ->get()
                ->sum(fn (SubscriptionPayment $payment): float => (float) ($payment->meta['subtotal'] ?? $payment->amount) - (float) ($payment->meta['credit'] ?? 0));

            $span = $period->starts_at->diffInSeconds($period->ends_at, true);
            $remaining = max($period->starts_at, now())->diffInSeconds($period->ends_at, true);

            if ($paid > 0 && $span > 0) {
                $credit += $paid * min(1, $remaining / $span);
            }
        }

        return round($credit, 2);
    }

    /**
     * Create a subscription for the clinic right away (manual / demo flow).
     * Any live subscription is retired first.
     */
    public function assignPlan(
        Clinic $clinic,
        Plan $plan,
        SubscriptionStatus $status = SubscriptionStatus::Active,
        ?CarbonInterface $startsAt = null,
        ?CarbonInterface $endsAt = null,
        BillingCycle $cycle = BillingCycle::Monthly,
    ): Subscription {
        return DB::transaction(function () use ($clinic, $plan, $status, $startsAt, $endsAt, $cycle): Subscription {
            $startsAt ??= now();
            $endsAt ??= $status === SubscriptionStatus::Trial
                ? now()->addDays(14)
                : $this->stackedPeriodEnd($clinic->id, $cycle);

            $this->retireLive($clinic->id);

            $subscription = Subscription::withoutGlobalScopes()->create([
                'clinic_id' => $clinic->id,
                'plan_id' => $plan->id,
                'status' => $status,
                'billing_cycle' => $cycle->value,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
            ]);

            $this->syncClinicStatus($clinic->id, $status);

            return $subscription->load('plan');
        });
    }

    /**
     * Assign a plan without online payment (Super Admin, or demo mode) and,
     * for active subscriptions, optionally record the payment and invoice it.
     */
    public function assignManually(
        Clinic $clinic,
        Plan $plan,
        SubscriptionStatus $status,
        ?CarbonInterface $endsAt,
        bool $recordPayment,
        int $assignedBy,
        BillingCycle $cycle = BillingCycle::Monthly,
        string $source = 'manual',
    ): Subscription {
        return DB::transaction(function () use ($clinic, $plan, $status, $endsAt, $recordPayment, $assignedBy, $cycle, $source): Subscription {
            $subscription = $this->assignPlan($clinic, $plan, $status, endsAt: $endsAt, cycle: $cycle);

            if ($recordPayment && $status === SubscriptionStatus::Active) {
                $price = $plan->priceFor($cycle) ?? (float) $plan->price_monthly;
                $amounts = $this->breakdown($price);

                $payment = SubscriptionPayment::withoutGlobalScopes()->create([
                    'subscription_id' => $subscription->id,
                    'clinic_id' => $clinic->id,
                    'amount' => $amounts['total'],
                    'currency' => $plan->currency ?? 'INR',
                    'status' => SubscriptionPayment::STATUS_PAID,
                    'meta' => ['source' => $source, 'assigned_by' => $assignedBy, 'subtotal' => $price, 'plan_name' => $plan->name]
                        + $amounts,
                    'paid_at' => now(),
                ]);

                $this->invoices->issueFor($payment, $subscription);
            }

            return $subscription;
        });
    }

    /**
     * Extend the subscription by one month or year, counted from the current
     * end date when it is still in the future, otherwise from now.
     */
    public function renew(Subscription $subscription, string $cycle = 'monthly'): Subscription
    {
        $billingCycle = BillingCycle::tryFrom($cycle) ?? BillingCycle::Monthly;

        return DB::transaction(function () use ($subscription, $billingCycle): Subscription {
            $base = $subscription->ends_at !== null && $subscription->ends_at->isFuture()
                ? $subscription->ends_at->copy()
                : now();

            $this->retireLive($subscription->clinic_id, [$subscription->id]);

            $subscription->forceFill([
                'status' => SubscriptionStatus::Active,
                'billing_cycle' => $billingCycle->value,
                'starts_at' => $subscription->starts_at ?? now(),
                'ends_at' => $base->addMonthsNoOverflow($billingCycle->months()),
                'cancelled_at' => null,
            ])->save();

            $this->syncClinicStatus($subscription->clinic_id, SubscriptionStatus::Active);

            return $subscription;
        });
    }

    /**
     * Cancel the subscription; access continues until the paid period ends.
     */
    public function cancel(Subscription $subscription): Subscription
    {
        $subscription->forceFill([
            'status' => SubscriptionStatus::Cancelled,
            'cancelled_at' => now(),
        ])->save();

        return $subscription;
    }

    /**
     * End the subscription immediately.
     */
    public function expire(Subscription $subscription): Subscription
    {
        $subscription->forceFill([
            'status' => SubscriptionStatus::Expired,
            'ends_at' => now(),
        ])->save();

        return $subscription;
    }

    /**
     * Start a checkout: a pending subscription that is activated on payment.
     */
    public function startPending(Clinic $clinic, Plan $plan, BillingCycle $cycle = BillingCycle::Monthly): Subscription
    {
        return Subscription::withoutGlobalScopes()->create([
            'clinic_id' => $clinic->id,
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Pending,
            'billing_cycle' => $cycle->value,
        ]);
    }

    /**
     * Mark a payment as paid, activate its subscription and issue the invoice.
     * Idempotent, so the browser callback and the webhook can both call it.
     *
     * Callers must have verified the payment with Razorpay first.
     *
     * @param  array<string, mixed>  $meta
     */
    public function markPaymentPaid(SubscriptionPayment $payment, ?string $razorpayPaymentId = null, array $meta = []): SubscriptionPayment
    {
        /** @var array{0: SubscriptionPayment, 1: SubscriptionInvoice|null} $result */
        $result = DB::transaction(function () use ($payment, $razorpayPaymentId, $meta): array {
            $locked = SubscriptionPayment::withoutGlobalScopes()
                ->lockForUpdate()
                ->findOrFail($payment->id);

            if ($locked->isPaid()) {
                return [$locked, null];
            }

            $locked->forceFill([
                'status' => SubscriptionPayment::STATUS_PAID,
                'razorpay_payment_id' => $razorpayPaymentId ?? $locked->razorpay_payment_id,
                'meta' => array_merge($locked->meta ?? [], $meta),
                'failure_reason' => null,
                'paid_at' => now(),
            ])->save();

            $subscription = Subscription::withoutGlobalScopes()
                ->lockForUpdate()
                ->findOrFail($locked->subscription_id);

            $this->activate($subscription);

            return [$locked, $this->invoices->issueFor($locked, $subscription->load('plan'))];
        });

        [$locked, $invoice] = $result;

        if ($invoice !== null) {
            $this->notifier->notifyOwners(
                Subscription::withoutGlobalScopes()->findOrFail($locked->subscription_id),
                SubscriptionBillingNotification::PAYMENT_RECEIVED,
                ['invoice_no' => $invoice->invoice_no, 'total' => $invoice->currency.' '.number_format((float) $invoice->total, 2)],
            );
        }

        return $locked;
    }

    /**
     * Record a failed payment attempt and tell the owner once. A paid or
     * refunded transaction is never downgraded. The checkout can still be
     * completed afterwards (Razorpay allows retries on the same order), in
     * which case markPaymentPaid overrides this.
     */
    public function markPaymentFailed(SubscriptionPayment $payment, ?string $reason = null, ?string $razorpayPaymentId = null): SubscriptionPayment
    {
        $reason = $reason !== null && $reason !== '' ? mb_substr($reason, 0, 250) : 'The payment was declined.';

        /** @var array{0: SubscriptionPayment, 1: bool} $result */
        $result = DB::transaction(function () use ($payment, $reason, $razorpayPaymentId): array {
            $locked = SubscriptionPayment::withoutGlobalScopes()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->isPaid() || $locked->isRefunded()) {
                return [$locked, false];
            }

            $alreadyFailed = $locked->status === SubscriptionPayment::STATUS_FAILED;
            $meta = $locked->meta ?? [];
            $meta['failed_attempts'] = (int) ($meta['failed_attempts'] ?? 0) + 1;

            $locked->forceFill([
                'status' => SubscriptionPayment::STATUS_FAILED,
                'failure_reason' => $reason,
                'razorpay_payment_id' => $razorpayPaymentId ?? $locked->razorpay_payment_id,
                'meta' => $meta,
            ])->save();

            return [$locked, ! $alreadyFailed];
        });

        [$locked, $shouldNotify] = $result;

        if ($shouldNotify) {
            $this->notifier->notifyOwners(
                Subscription::withoutGlobalScopes()->with('plan')->findOrFail($locked->subscription_id),
                SubscriptionBillingNotification::PAYMENT_FAILED,
                ['reason' => $reason],
            );
        }

        return $locked;
    }

    /**
     * Activate a pending subscription for its billing cycle. Renewing the
     * same plan while time is left stacks the new period after the current
     * one; any other case starts now and retires the previous subscriptions.
     */
    public function activate(Subscription $subscription): Subscription
    {
        $cycle = BillingCycle::tryFrom((string) $subscription->billing_cycle) ?? BillingCycle::Monthly;

        $stackOnto = Subscription::withoutGlobalScopes()
            ->where('clinic_id', $subscription->clinic_id)
            ->where('id', '!=', $subscription->id)
            ->where('plan_id', $subscription->plan_id)
            ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Cancelled->value])
            ->where('ends_at', '>', now())
            ->latest('ends_at')
            ->first();

        $this->retireLive($subscription->clinic_id, array_filter([$subscription->id, $stackOnto?->id]));

        if ($stackOnto !== null) {
            // Replaced by the renewal, but its paid time still runs out first.
            $stackOnto->forceFill([
                'status' => SubscriptionStatus::Cancelled,
                'cancelled_at' => $stackOnto->cancelled_at ?? now(),
            ])->save();
        }

        $startsAt = $stackOnto?->ends_at?->copy() ?? now();

        $subscription->forceFill([
            'status' => SubscriptionStatus::Active,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMonthsNoOverflow($cycle->months()),
            'cancelled_at' => null,
        ])->save();

        $this->syncClinicStatus($subscription->clinic_id, SubscriptionStatus::Active);

        return $subscription;
    }

    /**
     * End date for a new period that extends any unexpired active period
     * rather than overlapping it.
     */
    private function stackedPeriodEnd(int $clinicId, BillingCycle $cycle): CarbonInterface
    {
        $current = Subscription::withoutGlobalScopes()
            ->where('clinic_id', $clinicId)
            ->where('status', SubscriptionStatus::Active)
            ->whereNotNull('ends_at')
            ->where('ends_at', '>', now())
            ->latest('ends_at')
            ->first();

        return ($current?->ends_at ?? now())->copy()->addMonthsNoOverflow($cycle->months());
    }

    /**
     * Cancel (and cut short) every live subscription the clinic holds, except
     * the given ids.
     *
     * @param  array<int, int>  $exceptIds
     */
    private function retireLive(int $clinicId, array $exceptIds = []): void
    {
        $query = Subscription::withoutGlobalScopes()
            ->where('clinic_id', $clinicId)
            ->when($exceptIds !== [], fn ($query) => $query->whereNotIn('id', $exceptIds));

        (clone $query)
            ->whereIn('status', [
                SubscriptionStatus::Active->value,
                SubscriptionStatus::Trial->value,
                SubscriptionStatus::PastDue->value,
            ])
            ->update([
                'status' => SubscriptionStatus::Cancelled->value,
                'ends_at' => now(),
            ]);

        // Already-cancelled subscriptions with paid time left lose it too, so
        // its value is only ever credited once.
        (clone $query)
            ->where('status', SubscriptionStatus::Cancelled->value)
            ->where('ends_at', '>', now())
            ->update(['ends_at' => now()]);
    }

    /**
     * Keep the clinic's own status in step, without lifting a suspension.
     */
    private function syncClinicStatus(int $clinicId, SubscriptionStatus $status): void
    {
        $clinicStatus = match ($status) {
            SubscriptionStatus::Active => ClinicStatus::Active,
            SubscriptionStatus::Trial => ClinicStatus::Trial,
            default => null,
        };

        if ($clinicStatus === null) {
            return;
        }

        Clinic::whereKey($clinicId)
            ->where('status', '!=', ClinicStatus::Suspended->value)
            ->update(['status' => $clinicStatus->value]);
    }
}
