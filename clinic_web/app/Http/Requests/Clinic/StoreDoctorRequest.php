<?php

namespace App\Http\Requests\Clinic;

use App\Models\Doctor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreDoctorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Doctor::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merge = ['is_active' => $this->has('is_active') ? $this->boolean('is_active') : true];

        if ($this->filled('mobile')) {
            $merge['mobile'] = preg_replace('/[\s\-()]/', '', (string) $this->input('mobile'));
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->accountRules(),
            ...$this->profileRules($this->user()->clinic_id),
            'password' => ['required', 'string', Password::defaults()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function accountRules(?int $ignoreUserId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($ignoreUserId)],
            'mobile' => ['nullable', 'string', 'regex:/^\+?[0-9]{10,15}$/', Rule::unique('users', 'mobile')->ignore($ignoreUserId)],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function profileRules(int $clinicId, ?int $ignoreDoctorId = null): array
    {
        return [
            'specialization' => ['nullable', 'string', 'max:255'],
            'qualification' => ['nullable', 'string', 'max:255'],
            'registration_no' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('doctors', 'registration_no')->where('clinic_id', $clinicId)->ignore($ignoreDoctorId),
            ],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:80'],
            'consultation_fee' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'department_id' => [
                'nullable',
                'integer',
                Rule::exists('clinic_departments', 'id')->where('clinic_id', $clinicId)->whereNull('deleted_at'),
            ],
            'slot_duration_minutes' => ['required', 'integer', 'min:5', 'max:240'],
        ];
    }
}
