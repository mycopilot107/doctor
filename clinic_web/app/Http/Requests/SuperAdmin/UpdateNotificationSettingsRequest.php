<?php

namespace App\Http\Requests\SuperAdmin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateNotificationSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'notify_email_enabled' => $this->boolean('notify_email_enabled'),
            'notify_sms_enabled' => $this->boolean('notify_sms_enabled'),
            'notify_push_enabled' => $this->boolean('notify_push_enabled'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'notify_renewal_days' => ['required', 'integer', 'min:1', 'max:90'],
            'notify_email_enabled' => ['boolean'],
            'notify_sms_enabled' => ['boolean'],
            'notify_push_enabled' => ['boolean'],
            'notify_from_email' => ['nullable', 'email', 'max:255'],
        ];
    }
}
