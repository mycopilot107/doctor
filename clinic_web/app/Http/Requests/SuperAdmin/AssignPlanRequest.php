<?php

namespace App\Http\Requests\SuperAdmin;

use App\Enums\SubscriptionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = ['record_payment' => $this->boolean('record_payment')];

        // Posted to clinics/{clinic}/subscription: the clinic comes from the URL.
        if ($this->route('clinic') !== null) {
            $merge['clinic_id'] = $this->route('clinic')->getKey();
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'clinic_id' => ['required', 'integer', 'exists:clinics,id'],
            'plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'status' => ['required', Rule::in([SubscriptionStatus::Active->value, SubscriptionStatus::Trial->value])],
            'ends_at' => ['nullable', 'date', 'after:now'],
            'record_payment' => ['boolean'],
        ];
    }
}
