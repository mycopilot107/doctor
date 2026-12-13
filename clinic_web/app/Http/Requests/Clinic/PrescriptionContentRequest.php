<?php

namespace App\Http\Requests\Clinic;

use App\Models\Prescription;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared rules for prescription content. Every field is typed in by the
 * treating doctor; nothing here is generated or suggested by the system.
 */
abstract class PrescriptionContentRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Drop completely blank medicine rows that the web form submits.
        if (is_array($this->input('items'))) {
            $this->merge([
                'items' => array_values(array_filter(
                    $this->input('items'),
                    fn ($item) => is_array($item) && array_filter($item, fn ($value) => filled($value)) !== [],
                )),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function contentRules(): array
    {
        $clinicId = $this->user()->clinic_id;

        return [
            'symptoms' => ['nullable', 'string', 'max:5000'],
            'diagnosis' => ['nullable', 'string', 'max:5000'],
            'clinical_notes' => ['nullable', 'string', 'max:10000'],
            'lab_recommendations' => ['nullable', 'string', 'max:5000'],
            'follow_up_date' => ['nullable', 'date'],
            'follow_up_instructions' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.medicine_name' => ['required', 'string', 'max:255'],
            'items.*.medicine_id' => [
                'nullable',
                'integer',
                Rule::exists('medicines', 'id')->where(
                    fn ($query) => $query->whereNull('clinic_id')->orWhere('clinic_id', $clinicId),
                ),
            ],
            'items.*.dosage' => ['nullable', 'string', 'max:100'],
            'items.*.frequency' => ['nullable', 'string', 'max:100'],
            'items.*.duration' => ['nullable', 'string', 'max:100'],
            'items.*.food_timing' => ['nullable', Rule::in(array_keys(Prescription::foodTimingLabels()))],
            'items.*.instructions' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one medicine.',
            'items.min' => 'Add at least one medicine.',
            'items.*.medicine_name.required' => 'Each medicine row needs a medicine name.',
            'doctor_confirms_content.required' => 'Confirm that the content was entered and approved by the treating doctor.',
            'doctor_confirms_content.accepted_if' => 'Confirm that the content was entered and approved by the treating doctor.',
            'doctor_confirms_content.accepted' => 'Confirm that the content was entered and approved by the treating doctor.',
        ];
    }
}
