<?php

namespace App\Http\Requests\Clinic;

class AmendPrescriptionRequest extends PrescriptionContentRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('amend', $this->route('prescription')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->contentRules() + [
            'amendment_reason' => ['required', 'string', 'min:5', 'max:2000'],
            'doctor_confirms_content' => ['required', 'accepted'],
        ];
    }
}
