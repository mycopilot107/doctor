<?php

namespace App\Http\Requests\Clinic;

use Illuminate\Foundation\Http\FormRequest;

class FinalizePrescriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('finalize', $this->route('prescription')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'doctor_confirms_content' => ['required', 'accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'doctor_confirms_content.required' => 'Confirm that the content was entered and approved by the treating doctor.',
            'doctor_confirms_content.accepted' => 'Confirm that the content was entered and approved by the treating doctor.',
        ];
    }
}
