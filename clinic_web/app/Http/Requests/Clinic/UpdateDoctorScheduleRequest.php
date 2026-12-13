<?php

namespace App\Http\Requests\Clinic;

use App\Models\Doctor;
use Illuminate\Foundation\Http\FormRequest;

class UpdateDoctorScheduleRequest extends FormRequest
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
        return [
            'days' => ['required', 'array'],
            'days.*.enabled' => ['nullable', 'boolean'],
            'days.*.start_time' => ['nullable', 'required_if:days.*.enabled,1', 'date_format:H:i'],
            'days.*.end_time' => ['nullable', 'required_if:days.*.enabled,1', 'date_format:H:i', 'after:days.*.start_time'],
            'days.*.max_patients' => ['nullable', 'integer', 'min:1', 'max:500'],
        ];
    }

    /**
     * Only weekdays 0-6 are accepted.
     *
     * @return array<int, array<string, mixed>>
     */
    public function days(): array
    {
        return collect($this->validated('days'))
            ->filter(fn ($day, $weekday): bool => is_numeric($weekday) && $weekday >= 0 && $weekday <= 6)
            ->all();
    }
}
