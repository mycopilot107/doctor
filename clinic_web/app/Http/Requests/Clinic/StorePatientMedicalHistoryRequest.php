<?php

namespace App\Http\Requests\Clinic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePatientMedicalHistoryRequest extends FormRequest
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
        return [
            'condition_name' => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::in(['active', 'resolved', 'chronic'])],
            'diagnosed_on' => ['nullable', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
