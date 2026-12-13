<?php

namespace App\Http\Requests\Clinic;

use App\Models\Consultation;
use App\Models\Prescription;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreConsultationRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Doctors only; ownership of the appointment is checked in the controller.
        return $this->user()?->can('create', Consultation::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        // Drop blank prescription rows that the web form submits.
        if (is_array($this->input('prescriptions'))) {
            $this->merge([
                'prescriptions' => array_values(array_filter(
                    $this->input('prescriptions'),
                    fn ($line) => is_array($line) && filled($line['medicine_name'] ?? null),
                )),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'appointment_id' => [
                'required',
                'integer',
                Rule::exists('appointments', 'id')->where('clinic_id', $this->user()->clinic_id),
            ],
            'chief_complaint' => ['nullable', 'string', 'max:5000'],
            'diagnosis' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'mark_completed' => ['boolean'],
            'prescriptions' => ['nullable', 'array', 'max:50'],
            'prescriptions.*.medicine_name' => ['required', 'string', 'max:255'],
            'prescriptions.*.dosage' => ['nullable', 'string', 'max:100'],
            'prescriptions.*.frequency' => ['nullable', 'string', 'max:100'],
            'prescriptions.*.duration' => ['nullable', 'string', 'max:100'],
            'prescriptions.*.food_timing' => ['nullable', Rule::in(array_keys(Prescription::foodTimingLabels()))],
            'prescriptions.*.instructions' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
