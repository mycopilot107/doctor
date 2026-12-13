<?php

namespace App\Http\Requests\SuperAdmin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'app_name' => ['required', 'string', 'max:100'],
            'support_email' => ['nullable', 'email', 'max:255'],
            'support_phone' => ['nullable', 'string', 'max:30'],
            'default_timezone' => ['nullable', 'timezone:all'],
            'default_currency' => ['nullable', 'string', 'size:3'],
            'razorpay_mode' => ['required', Rule::in(['test', 'live'])],
            'invoice_prefix' => ['nullable', 'string', 'max:10'],
            'gst_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'grace_days' => ['nullable', 'integer', 'min:0', 'max:60'],
            'seller_name' => ['nullable', 'string', 'max:255'],
            'seller_gstin' => ['nullable', 'string', 'max:15'],
            'seller_address' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
