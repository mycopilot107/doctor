<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Services\Auth\AuthService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('mobile')) && trim($this->input('mobile')) !== '') {
            $this->merge(['mobile' => app(AuthService::class)->normalizeMobile(trim($this->input('mobile')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'mobile' => [
                'sometimes',
                'nullable',
                'string',
                'regex:/^\+?[0-9]{10,15}$/',
                Rule::unique('users', 'mobile')->ignore($this->user()->id),
            ],
        ];
    }
}
