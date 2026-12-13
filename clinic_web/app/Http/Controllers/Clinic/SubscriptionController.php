<?php

namespace App\Http\Controllers\Clinic;

use App\Enums\BillingCycle;
use App\Enums\PlanFeature;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\CreateSubscriptionOrderRequest;
use App\Models\Clinic;
use App\Models\Plan;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Services\Subscription\PlanAccessService;
use App\Services\Subscription\RazorpayService;
use App\Services\Subscription\SubscriptionInvoiceService;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Billing portal for the clinic owner. Deliberately not behind the
 * "subscribed" middleware so an expired clinic can renew.
 *
 * The order/verify endpoints return JSON and are reused by the API controller.
 */
class SubscriptionController extends Controller
{
    public function __construct(
        protected readonly SubscriptionService $subscriptions,
        protected readonly RazorpayService $razorpay,
        protected readonly PlanAccessService $planAccess,
        protected readonly SubscriptionInvoiceService $invoices,
    ) {}

    public function show(Request $request): View
    {
        $this->authorize('manage-subscription');

        $clinic = $request->user()->clinic;
        $plans = Plan::where('is_active', true)->orderBy('price_monthly')->get();
        $feature = PlanFeature::tryFrom((string) $request->query('feature'));

        return view('clinic.subscription.show', [
            'clinic' => $clinic,
            'subscription' => $this->subscriptions->currentFor($clinic),
            'plans' => $plans,
            'quotes' => $this->quotes($clinic, $plans),
            'usage' => $this->planAccess->summary($clinic),
            'payments' => SubscriptionPayment::with(['subscription.plan', 'invoice'])->latest('id')->limit(10)->get(),
            'upgradeFeature' => $feature,
            'suggestedPlan' => $feature === null ? null : $this->planAccess->cheapestPlanWith($feature),
            'razorpayConfigured' => $this->razorpay->isConfigured(),
            'manualActivation' => $this->razorpay->allowsManualActivation(),
        ]);
    }

    /**
     * Start a checkout for a plan and billing cycle.
     */
    public function order(CreateSubscriptionOrderRequest $request): JsonResponse
    {
        $this->authorize('manage-subscription');

        $user = $request->user();
        $clinic = $user->clinic;
        $plan = Plan::findOrFail($request->validated('plan_id'));
        $cycle = $request->billingCycle();

        abort_unless($clinic->status->canAccess(), 403, 'Your clinic account is suspended. Please contact support.');

        $this->assertPlanFits($clinic, $plan);

        if ($this->razorpay->isConfigured()) {
            try {
                $result = $this->razorpay->createOrder($clinic, $plan, $cycle);
            } catch (ValidationException $e) {
                throw $e;
            } catch (Throwable $e) {
                Log::error('Razorpay order creation failed', ['clinic_id' => $clinic->id, 'error' => $e->getMessage()]);

                return response()->json(['message' => 'Could not start the payment. Please try again.'], 502);
            }

            return response()->json([
                'mode' => 'razorpay',
                'key' => $this->razorpay->publicKey(),
                'order_id' => $result['order']['id'],
                'amount' => $result['order']['amount'],
                'currency' => $result['order']['currency'],
                'name' => config('app.name'),
                'description' => "{$plan->name} plan ({$cycle->label()})",
                'quote' => $result['quote'],
                'prefill' => [
                    'name' => $user->name,
                    'email' => $user->email,
                    'contact' => $user->mobile,
                ],
            ]);
        }

        if ($this->razorpay->allowsManualActivation()) {
            // Validates the plan is sold on this cycle before activating.
            $this->subscriptions->quote($clinic, $plan, $cycle);

            $this->subscriptions->assignManually(
                $clinic,
                $plan,
                SubscriptionStatus::Active,
                null,
                true,
                $user->id,
                $cycle,
                'manual_demo',
            );

            $this->flash($request, 'Plan activated (demo mode, no payment taken).');

            return response()->json([
                'mode' => 'manual',
                'message' => 'Plan activated (demo mode).',
                'redirect' => route('clinic.subscription.show'),
            ]);
        }

        return response()->json([
            'message' => 'Online payments are not configured yet. Please contact support to activate a plan.',
        ], 422);
    }

    /**
     * Verify the Razorpay checkout callback and activate the subscription.
     * The plan is only activated after Razorpay itself confirms the payment.
     */
    public function verify(Request $request): JsonResponse
    {
        $this->authorize('manage-subscription');

        $data = $request->validate([
            'razorpay_order_id' => ['required', 'string', 'max:100'],
            'razorpay_payment_id' => ['required', 'string', 'max:100'],
            'razorpay_signature' => ['required', 'string', 'max:255'],
        ]);

        $this->razorpay->confirmPayment(
            $request->user()->clinic,
            $data['razorpay_order_id'],
            $data['razorpay_payment_id'],
            $data['razorpay_signature'],
        );

        $this->flash($request, 'Payment verified. Your subscription is active.');

        return response()->json([
            'message' => 'Payment verified. Your subscription is active.',
            'redirect' => route('clinic.subscription.show'),
        ]);
    }

    /**
     * Download a subscription tax invoice as PDF.
     */
    public function invoice(Request $request, int $invoice): Response
    {
        $this->authorize('manage-subscription');

        $record = SubscriptionInvoice::query()->findOrFail($invoice);

        return $this->invoices->renderPdf($record)->download($record->fileName());
    }

    /**
     * Server-side price of each plan on each cycle for this clinic.
     *
     * @param  iterable<int, Plan>  $plans
     * @return array<int, array<string, array<string, mixed>|null>>
     */
    protected function quotes(Clinic $clinic, iterable $plans): array
    {
        $quotes = [];

        foreach ($plans as $plan) {
            foreach (BillingCycle::cases() as $cycle) {
                try {
                    $quotes[$plan->id][$cycle->value] = $this->subscriptions->quote($clinic, $plan, $cycle);
                } catch (ValidationException) {
                    $quotes[$plan->id][$cycle->value] = null;
                }
            }
        }

        return $quotes;
    }

    /**
     * Refuse to move onto a plan the clinic's current usage does not fit.
     * Renewing the current plan is always allowed.
     *
     * @throws ValidationException
     */
    protected function assertPlanFits(Clinic $clinic, Plan $plan): void
    {
        if ($this->subscriptions->currentFor($clinic)?->plan_id === $plan->id) {
            return;
        }

        $overages = $this->planAccess->overages($clinic, $plan);

        if ($overages !== []) {
            throw ValidationException::withMessages([
                'plan_id' => [implode(' ', $overages).' Reduce your usage to fit this plan first, then choose it.'],
            ]);
        }
    }

    private function flash(Request $request, string $message): void
    {
        if ($request->hasSession()) {
            $request->session()->flash('status', $message);
        }
    }
}
