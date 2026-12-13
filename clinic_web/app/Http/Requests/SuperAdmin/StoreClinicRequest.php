<?php

namespace App\Http\Requests\SuperAdmin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreClinicRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $slug = Str::slug((string) ($this->input('slug') ?: $this->input('name')));

        $merge = ['slug' => $slug];

        if ($this->filled('owner_mobile')) {
            $merge['owner_mobile'] = preg_replace('/[\s\-()]/', '', (string) $this->input('owner_mobile'));
        }

        if ($this->filled('gstin')) {
            $merge['gstin'] = strtoupper((string) $this->input('gstin'));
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
            'slug' => ['required', 'string', 'max:255', 'unique:clinics,slug'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'gstin' => ['nullable', 'string', 'size:15'],
            'address' => ['nullable', 'string', 'max:1000'],

            'owner_name' => ['required', 'string', 'max:255'],
            'owner_email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'owner_mobile' => ['nullable', 'string', 'regex:/^\+?[0-9]{10,15}$/', 'unique:users,mobile'],
            'owner_password' => ['required', 'string', Password::defaults()],

            'plan_id' => ['nullable', Rule::exists('subscription_plans', 'id')->where('is_active', true)],
            'trial_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ];
    }
}
