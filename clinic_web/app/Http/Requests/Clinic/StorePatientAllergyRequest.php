<?php

namespace App\Http\Requests\Clinic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePatientAllergyRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The patient policy is checked in the controller against the bound model.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $patient = $this->route('patient');

        return [
            'allergen' => [
                'required',
                'string',
                'max:255',
                Rule::unique('patient_allergies', 'allergen')
                    ->where('patient_id', $patient?->id)
                    ->whereNull('deleted_at'),
            ],
            'severity' => ['required', Rule::in(['mild', 'moderate', 'severe'])],
            'reaction' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
