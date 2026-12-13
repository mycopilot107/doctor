<?php

namespace App\Http\Requests\Clinic;

use Illuminate\Foundation\Http\FormRequest;

class SharePrescriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('share', $this->route('prescription')) ?? false;
    }

    /**
     * Defaults to the patient's email on file when no address is typed.
     */
    protected function prepareForValidation(): void
    {
        if (blank($this->input('email'))) {
            $this->merge(['email' => $this->route('prescription')?->patient?->email]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email:rfc', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Enter an email address; the patient has none on file.',
        ];
    }
}
