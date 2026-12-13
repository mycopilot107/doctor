<?php

namespace App\Http\Requests\Clinic;

use Illuminate\Validation\Rule;

class UpdatePrescriptionRequest extends PrescriptionContentRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('prescription')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->contentRules() + [
            'action' => ['nullable', Rule::in(['draft', 'finalize'])],
            'doctor_confirms_content' => ['nullable', 'accepted_if:action,finalize'],
        ];
    }
}
