<?php

namespace App\Http\Requests\Clinic;

use App\Models\ClinicHoliday;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreClinicHolidayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows('manage-clinic-settings');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['is_recurring_yearly' => $this->boolean('is_recurring_yearly')]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'holiday_date' => [
                'required',
                'date',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $exists = ClinicHoliday::query()
                        ->whereOnDate('holiday_date', $value)
                        ->when($this->route('holiday'), fn ($query, ClinicHoliday $holiday) => $query->whereKeyNot($holiday->getKey()))
                        ->exists();

                    if ($exists) {
                        $fail('A holiday is already recorded for this date.');
                    }
                },
            ],
            'title' => ['required', 'string', 'max:255'],
            'is_recurring_yearly' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
