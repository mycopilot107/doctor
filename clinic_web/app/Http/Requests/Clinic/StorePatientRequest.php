<?php

namespace App\Http\Requests\Clinic;

use App\Models\Patient;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Subclasses (update) are authorized against the bound model in the controller.
        return $this instanceof UpdatePatientRequest
            || ($this->user()?->can('create', Patient::class) ?? false);
    }

    protected function prepareForValidation(): void
    {
        foreach (['mobile', 'emergency_contact_mobile'] as $field) {
            if ($this->filled($field)) {
                $this->merge([
                    $field => preg_replace('/[\s\-()]/', '', (string) $this->input($field)),
                ]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'string', 'regex:/^\+?[0-9]{10,15}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'dob' => ['nullable', 'date', 'before_or_equal:today'],
            'gender' => ['nullable', Rule::in(Patient::GENDERS)],
            'blood_group' => ['nullable', Rule::in(Patient::BLOOD_GROUPS)],
            'address' => ['nullable', 'string', 'max:1000'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_mobile' => ['nullable', 'string', 'regex:/^\+?[0-9]{10,15}$/'],
            'id_proof_type' => ['nullable', Rule::in(array_keys(Patient::ID_PROOF_TYPES))],
            'id_proof_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'whatsapp_consent' => ['nullable', 'boolean'],
        ];
    }
}
