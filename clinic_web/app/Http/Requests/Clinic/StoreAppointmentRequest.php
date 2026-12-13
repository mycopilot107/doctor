<?php

namespace App\Http\Requests\Clinic;

use App\Enums\UserRole;
use App\Models\Appointment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Appointment::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $isWalkIn = $this->boolean('walk_in');

        $this->merge([
            'walk_in' => $isWalkIn,
            // Walk-ins are always seen today.
            'appointment_date' => $isWalkIn ? today()->toDateString() : $this->input('appointment_date'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $clinicId = $this->user()->clinic_id;

        return [
            'patient_id' => [
                'required',
                'integer',
                Rule::exists('patients', 'id')->where('clinic_id', $clinicId)->whereNull('deleted_at'),
            ],
            'doctor_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')
                    ->where('clinic_id', $clinicId)
                    ->where('role', UserRole::Doctor->value)
                    ->where('is_active', true),
            ],
            'appointment_date' => ['required', 'date', 'after_or_equal:today'],
            'slot_time' => ['nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'walk_in' => ['boolean'],
        ];
    }
}
