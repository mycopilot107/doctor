<?php

namespace App\Http\Requests\Clinic;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $clinicId = $this->user()->clinic_id;

        return [
            'patient_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('patients', 'id')->where('clinic_id', $clinicId)->whereNull('deleted_at'),
            ],
            'doctor_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('users', 'id')
                    ->where('clinic_id', $clinicId)
                    ->where('role', UserRole::Doctor->value)
                    ->where('is_active', true),
            ],
            'appointment_date' => ['sometimes', 'required', 'date', 'after_or_equal:today'],
            'slot_time' => ['nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
