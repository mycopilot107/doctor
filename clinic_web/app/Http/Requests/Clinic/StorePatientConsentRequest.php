<?php

namespace App\Http\Requests\Clinic;

use App\Enums\ConsentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePatientConsentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('consent.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([ConsentStatus::OptedIn->value, ConsentStatus::OptedOut->value])],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
