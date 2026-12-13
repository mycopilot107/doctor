<?php

namespace App\Services\Subscription;

use App\Enums\BillingCycle;
use App\Models\Clinic;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Razorpay Orders integration for prepaid monthly / yearly subscriptions.
 *
 * Payment success is never taken from the browser: both the checkout callback
 * and the webhook end up in markPaymentPaid only after the payment has been
 * confirmed with Razorpay (signature check plus a server-side lookup of the
 * payment's order, amount and status, or a signed webhook that carries the
 * same data).
 */
class RazorpayService
{
    private const API_BASE = 'https://api.razorpay.com/v1';

    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function isConfigured(): bool
    {
        return filled(config('services.razorpay.key')) && filled(config('services.razorpay.secret'));
    }

    /**
     * Whether a clinic owner may activate a plan without paying (demo only).
     */
    public function allowsManualActivation(): bool
    {
        return (bool) config('services.razorpay.allow_manual_activation');
    }

    public function publicKey(): ?string
    {
        return config('services.razorpay.key');
    }

    /**
     * Create a Razorpay order for the plan and cycle and record it locally as
     * a pending subscription + payment. The amount comes from the server-side
     * quote, never from the request.
     *
     * @return array{payment: SubscriptionPayment, order: array<string, mixed>, quote: array<string, mixed>}
     *
     * @throws ValidationException when the plan cannot be bought on that cycle
     */
    public function createOrder(Clinic $clinic, Plan $plan, BillingCycle $cycle = BillingCycle::Monthly): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Razorpay is not configured.');
        }

        $quote = $this->subscriptions->quote($clinic, $plan, $cycle);

        $response = $this->client()
            ->post(self::API_BASE.'/orders', [
                'amount' => $this->toPaise($quote['total']),
                'currency' => 'INR',
                'receipt' => 'clinic-'.$clinic->id.'-'.now()->timestamp,
                'notes' => [
                    'clinic_id' => (string) $clinic->id,
                    'plan_id' => (string) $plan->id,
                    'billing_cycle' => $cycle->value,
                ],
            ])
            ->throw();

        /** @var array<string, mixed> $order */
        $order = $response->json();

        $payment = DB::transaction(function () use ($clinic, $plan, $cycle, $order, $quote): SubscriptionPayment {
            $subscription = $this->subscriptions->startPending($clinic, $plan, $cycle);

            return SubscriptionPayment::withoutGlobalScopes()->create([
                'subscription_id' => $subscription->id,
                'clinic_id' => $clinic->id,
                'amount' => $quote['total'],
                'currency' => 'INR',
                'razorpay_order_id' => $order['id'],
                'status' => SubscriptionPayment::STATUS_CREATED,
                'meta' => [
                    'plan_id' => $plan->id,
                    'plan_name' => $plan->name,
                    'billing_cycle' => $cycle->value,
                    'subtotal' => $quote['plan_price'],
                    'credit' => $quote['credit'],
                    'tax_percent' => $quote['tax_percent'],
                    'tax' => $quote['tax'],
                ],
            ]);
        });

        return ['payment' => $payment, 'order' => $order, 'quote' => $quote];
    }

    /**
     * Verify the checkout callback signature: HMAC-SHA256 of "order|payment".
     */
    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool
    {
        $secret = (string) config('services.razorpay.secret');

        if ($secret === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $orderId.'|'.$paymentId, $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * Confirm a checkout for the given clinic and activate its subscription.
     *
     * The callback signature only proves the browser holds data Razorpay
     * produced; the payment is then looked up with Razorpay before anything
     * is activated.
     *
     * @throws ValidationException
     */
    public function confirmPayment(Clinic $clinic, string $orderId, string $paymentId, string $signature): SubscriptionPayment
    {
        $payment = SubscriptionPayment::withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)
            ->where('razorpay_order_id', $orderId)
            ->first();

        if ($payment === null) {
            throw ValidationException::withMessages(['razorpay_order_id' => ['Unknown order.']]);
        }

        if ($payment->isPaid()) {
            return $payment;
        }

        if (! $this->verifyPaymentSignature($orderId, $paymentId, $signature)) {
            Log::warning('Razorpay checkout signature mismatch', ['clinic_id' => $clinic->id, 'order_id' => $orderId]);

            throw ValidationException::withMessages(['razorpay_signature' => ['Payment signature could not be verified.']]);
        }

        return $this->settleFromGateway($payment, $paymentId, 'checkout');
    }

    /**
     * Look the payment up with Razorpay and settle the local transaction from
     * what Razorpay reports. Captures an authorised payment first.
     *
     * @throws ValidationException
     */
    public function settleFromGateway(SubscriptionPayment $payment, string $paymentId, string $source): SubscriptionPayment
    {
        try {
            $remote = $this->client()->get(self::API_BASE.'/payments/'.urlencode($paymentId))->throw()->json();
        } catch (Throwable $e) {
            Log::error('Razorpay payment lookup failed', ['payment_id' => $paymentId, 'error' => $e->getMessage()]);

            throw ValidationException::withMessages(['razorpay_payment_id' => [
                'We could not confirm your payment with Razorpay yet. If money was deducted, your plan activates automatically within a few minutes.',
            ]]);
        }

        if (($remote['order_id'] ?? null) !== $payment->razorpay_order_id || ! $this->amountMatches($payment, $remote)) {
            Log::warning('Razorpay payment does not match the order', [
                'order_id' => $payment->razorpay_order_id,
                'payment_id' => $paymentId,
            ]);

            throw ValidationException::withMessages(['razorpay_payment_id' => ['This payment does not match the order.']]);
        }

        $status = $remote['status'] ?? null;

        if ($status === 'authorized') {
            $status = $this->capture($payment, $paymentId);
        }

        if ($status === 'captured') {
            return $this->subscriptions->markPaymentPaid($payment, $paymentId, ['verified_via' => $source]);
        }

        if ($status === 'failed') {
            $this->subscriptions->markPaymentFailed($payment, $remote['error_description'] ?? null, $paymentId);

            throw ValidationException::withMessages(['razorpay_payment_id' => [
                'The payment failed'.(filled($remote['error_description'] ?? null) ? ': '.$remote['error_description'] : '.').' You have not been charged.',
            ]]);
        }

        throw ValidationException::withMessages(['razorpay_payment_id' => ['The payment has not been completed yet.']]);
    }

    /**
     * Process a webhook delivery. Idempotent.
     *
     * @return array{handled: bool, event: string|null}
     *
     * @throws InvalidArgumentException when the signature is missing or invalid
     */
    public function handleWebhook(string $payload, ?string $signature): array
    {
        // Webhooks need their own secret (Razorpay dashboard > Webhooks); never reuse the API key secret.
        $secret = (string) config('services.razorpay.webhook_secret');

        if ($secret === '' || $signature === null || $signature === '') {
            throw new InvalidArgumentException('Webhook signature is missing.');
        }

        if (! hash_equals(hash_hmac('sha256', $payload, $secret), $signature)) {
            throw new InvalidArgumentException('Webhook signature is invalid.');
        }

        $data = json_decode($payload, true);
        $event = is_array($data) ? ($data['event'] ?? null) : null;

        if (! is_array($data) || $event === null) {
            return ['handled' => false, 'event' => null];
        }

        $paymentEntity = $data['payload']['payment']['entity'] ?? [];
        $orderEntity = $data['payload']['order']['entity'] ?? [];
        $orderId = $paymentEntity['order_id'] ?? $orderEntity['id'] ?? null;
        $paymentId = $paymentEntity['id'] ?? null;

        if ($orderId === null) {
            return ['handled' => false, 'event' => $event];
        }

        $payment = SubscriptionPayment::withoutGlobalScopes()
            ->where('razorpay_order_id', $orderId)
            ->first();

        if ($payment === null) {
            Log::warning('Razorpay webhook for unknown order', ['event' => $event, 'order_id' => $orderId]);

            return ['handled' => false, 'event' => $event];
        }

        switch ($event) {
            case 'payment.captured':
            case 'order.paid':
                if (! $this->amountMatches($payment, $paymentEntity)) {
                    Log::warning('Razorpay webhook amount does not match the order', ['order_id' => $orderId]);

                    return ['handled' => false, 'event' => $event];
                }

                $this->subscriptions->markPaymentPaid($payment, $paymentId, ['verified_via' => 'webhook']);

                return ['handled' => true, 'event' => $event];

            case 'payment.authorized':
                // Manual-capture accounts: capture it, then settle.
                if ($paymentId === null || $payment->isPaid()) {
                    return ['handled' => false, 'event' => $event];
                }

                try {
                    $this->settleFromGateway($payment, (string) $paymentId, 'webhook');
                } catch (ValidationException) {
                    return ['handled' => false, 'event' => $event];
                }

                return ['handled' => true, 'event' => $event];

            case 'payment.failed':
                $this->subscriptions->markPaymentFailed(
                    $payment,
                    $paymentEntity['error_description'] ?? null,
                    $paymentId,
                );

                return ['handled' => true, 'event' => $event];

            default:
                return ['handled' => false, 'event' => $event];
        }
    }

    /**
     * Capture an authorised payment; returns the resulting Razorpay status.
     */
    private function capture(SubscriptionPayment $payment, string $paymentId): ?string
    {
        try {
            $captured = $this->client()
                ->asForm()
                ->post(self::API_BASE.'/payments/'.urlencode($paymentId).'/capture', [
                    'amount' => $this->toPaise((float) $payment->amount),
                    'currency' => $payment->currency ?: 'INR',
                ])
                ->throw()
                ->json();
        } catch (Throwable $e) {
            Log::error('Razorpay capture failed', ['payment_id' => $paymentId, 'error' => $e->getMessage()]);

            return null;
        }

        return $captured['status'] ?? null;
    }

    /**
     * Whether the gateway's amount and currency equal what we asked for.
     *
     * @param  array<string, mixed>  $remote
     */
    private function amountMatches(SubscriptionPayment $payment, array $remote): bool
    {
        return isset($remote['amount'])
            && (int) $remote['amount'] === $this->toPaise((float) $payment->amount)
            && ($remote['currency'] ?? 'INR') === ($payment->currency ?: 'INR');
    }

    private function toPaise(float $rupees): int
    {
        return (int) round($rupees * 100);
    }

    private function client(): PendingRequest
    {
        return Http::withBasicAuth(
            (string) config('services.razorpay.key'),
            (string) config('services.razorpay.secret'),
        )->acceptJson()->timeout(15);
    }
}
