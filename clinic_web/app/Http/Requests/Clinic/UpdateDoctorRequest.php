<?php

namespace App\Http\Requests\Clinic;

use App\Models\Doctor;
use Illuminate\Validation\Rules\Password;

class UpdateDoctorRequest extends StoreDoctorRequest
{
    public function authorize(): bool
    {
        $doctor = $this->route('doctor');

        return $doctor instanceof Doctor && ($this->user()?->can('update', $doctor) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Doctor $doctor */
        $doctor = $this->route('doctor');

        return [
            ...$this->accountRules($doctor->user_id),
            ...$this->profileRules($this->user()->clinic_id, $doctor->id),
            'password' => ['nullable', 'string', Password::defaults()],
        ];
    }
}
