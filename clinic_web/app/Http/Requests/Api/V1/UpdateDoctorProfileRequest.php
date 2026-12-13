<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Doctor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDoctorProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isDoctor() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $doctorId = Doctor::query()->where('user_id', $this->user()->id)->value('id');

        return [
            'specialization' => ['sometimes', 'nullable', 'string', 'max:255'],
            'qualification' => ['sometimes', 'nullable', 'string', 'max:255'],
            'registration_no' => [
                'sometimes',
                'nullable',
                'string',
                'max:50',
                Rule::unique('doctors', 'registration_no')
                    ->where('clinic_id', $this->user()->clinic_id)
                    ->ignore($doctorId),
            ],
            'consultation_fee' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999'],
        ];
    }
}
