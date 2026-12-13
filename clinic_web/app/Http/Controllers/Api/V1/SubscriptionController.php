<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Clinic\SubscriptionController as ClinicSubscriptionController;
use App\Http\Resources\Api\V1\PlanResource;
use App\Http\Resources\Api\V1\SubscriptionInvoiceResource;
use App\Http\Resources\Api\V1\SubscriptionResource;
use App\Models\Plan;
use App\Models\SubscriptionInvoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API billing portal for the clinic owner. order(), verify() and invoice()
 * are inherited from the web controller (JSON / PDF responses).
 */
class SubscriptionController extends ClinicSubscriptionController
{
    public function summary(Request $request): JsonResponse
    {
        $this->authorize('manage-subscription');

        $clinic = $request->user()->clinic;
        $subscription = $this->subscriptions->currentFor($clinic);
        $plans = Plan::where('is_active', true)->orderBy('price_monthly')->get();

        return response()->json([
            'subscription' => $subscription === null ? null : new SubscriptionResource($subscription),
            'plans' => PlanResource::collection($plans),
            'quotes' => $this->quotes($clinic, $plans),
            'usage' => $this->planAccess->summary($clinic),
            'invoices' => SubscriptionInvoiceResource::collection(
                SubscriptionInvoice::query()->latest('id')->limit(12)->get(),
            ),
            'payments_configured' => $this->razorpay->isConfigured(),
        ]);
    }
}
