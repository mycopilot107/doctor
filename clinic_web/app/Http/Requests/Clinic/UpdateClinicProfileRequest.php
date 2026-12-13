<?php

namespace App\Http\Requests\Clinic;

use App\Models\Clinic;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateClinicProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows('manage-clinic-settings');
    }

    protected function prepareForValidation(): void
    {
        $merge = [
            'gst_enabled' => $this->boolean('gst_enabled'),
        ];

        if ($this->filled('gstin')) {
            $merge['gstin'] = strtoupper(trim((string) $this->input('gstin')));
        }

        $timings = $this->input('timings');

        if (is_array($timings)) {
            foreach (array_keys(Clinic::weekdayLabels()) as $day) {
                $timings[$day]['closed'] = ! empty($timings[$day]['closed']);
            }

            $merge['timings'] = $timings;
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'gstin' => ['nullable', 'string', 'size:15', 'regex:/^[0-9A-Z]{15}$/'],
            'default_consultation_fee' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'gst_enabled' => ['boolean'],
            'gst_percent' => [Rule::requiredIf(fn (): bool => $this->boolean('gst_enabled')), 'nullable', 'numeric', 'min:0', 'max:100'],
            'timings' => ['nullable', 'array'],
            'timings.*.closed' => ['boolean'],
            'timings.*.open' => ['nullable', 'date_format:H:i'],
            'timings.*.close' => ['nullable', 'date_format:H:i', 'after:timings.*.open'],
        ];
    }
}
