<?php

namespace App\Http\Requests\SuperAdmin;

use App\Enums\PlanFeature;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StorePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $features = $this->input('features');

        // The web form posts one feature per line.
        if (is_string($features)) {
            $features = array_values(array_filter(array_map('trim', preg_split('/\R/', $features) ?: [])));
        }

        $isFree = $this->boolean('is_free');

        $merge = [
            'slug' => Str::slug((string) ($this->input('slug') ?: $this->input('name'))),
            'features' => $features,
            'is_active' => $this->boolean('is_active'),
            'is_free' => $isFree,
            'currency' => strtoupper((string) ($this->input('currency') ?: 'INR')),
            'trial_days' => $this->input('trial_days') ?? 0,
        ];

        // A free plan never carries a price.
        if ($isFree) {
            $merge['price_monthly'] = 0;
            $merge['price_yearly'] = null;
        }

        // The web form marks that the capability checkboxes were rendered, so
        // that unchecking every box means "no features" rather than "unchanged".
        if ($this->has('capabilities') || $this->has('capabilities_submitted')) {
            $merge['capabilities'] = array_values(array_filter((array) $this->input('capabilities', [])));
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'unique:subscription_plans,slug'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price_monthly' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'price_yearly' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'currency' => ['required', 'string', 'size:3'],
            'max_users' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'max_doctors' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'max_staff' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'max_patients' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'max_storage_mb' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:365'],
            'is_free' => ['boolean'],
            'features' => ['nullable', 'array'],
            'features.*' => ['string', 'max:255'],
            'capabilities' => ['sometimes', 'array'],
            'capabilities.*' => ['string', Rule::in(PlanFeature::values())],
            'is_active' => ['boolean'],
        ];
    }
}
