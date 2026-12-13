<?php

namespace App\Http\Requests\Clinic;

use App\Enums\BillingCycle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateSubscriptionOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The amount is deliberately not an input: it is always quoted by the server.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', Rule::exists('subscription_plans', 'id')->where('is_active', true)],
            'billing_cycle' => ['nullable', Rule::enum(BillingCycle::class)],
        ];
    }

    public function billingCycle(): BillingCycle
    {
        return BillingCycle::tryFrom((string) $this->validated('billing_cycle')) ?? BillingCycle::Monthly;
    }
}
