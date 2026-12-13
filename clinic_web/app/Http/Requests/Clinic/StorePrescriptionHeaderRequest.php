<?php

namespace App\Http\Requests\Clinic;

use App\Models\Prescription;
use Illuminate\Validation\Rule;

class StorePrescriptionHeaderRequest extends PrescriptionContentRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Prescription::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $clinicId = $this->user()->clinic_id;

        return array_merge($this->contentRules(), [
            'follow_up_date' => ['nullable', 'date', 'after_or_equal:today'],
            'patient_id' => [
                'required_without:consultation_id',
                'nullable',
                'integer',
                Rule::exists('patients', 'id')->where('clinic_id', $clinicId)->whereNull('deleted_at'),
            ],
            'consultation_id' => [
                'nullable',
                'integer',
                Rule::exists('consultations', 'id')->where('clinic_id', $clinicId)->whereNull('deleted_at'),
            ],
            'action' => ['nullable', Rule::in(['draft', 'finalize'])],
            'doctor_confirms_content' => ['nullable', 'accepted_if:action,finalize'],
        ]);
    }
}
