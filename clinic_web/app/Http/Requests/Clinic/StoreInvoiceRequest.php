<?php

namespace App\Http\Requests\Clinic;

use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Invoice::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        // Drop blank item rows that the web form submits.
        if (is_array($this->input('items'))) {
            $this->merge([
                'items' => array_values(array_filter(
                    $this->input('items'),
                    fn ($item) => is_array($item) && filled($item['description'] ?? null),
                )),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $clinicId = $this->user()->clinic_id;

        return [
            'patient_id' => [
                'required_without:appointment_id',
                'nullable',
                'integer',
                Rule::exists('patients', 'id')->where('clinic_id', $clinicId)->whereNull('deleted_at'),
            ],
            'appointment_id' => [
                'nullable',
                'integer',
                Rule::exists('appointments', 'id')->where('clinic_id', $clinicId),
            ],
            'status' => ['nullable', Rule::in(['draft', 'unpaid'])],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ];
    }
}
