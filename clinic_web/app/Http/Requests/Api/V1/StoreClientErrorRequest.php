<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Crash / error report from the mobile app.
 */
class StoreClientErrorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:1000'],
            'stack' => ['nullable', 'string', 'max:8000'],
            'fatal' => ['sometimes', 'boolean'],
            'app_version' => ['nullable', 'string', 'max:40'],
            'platform' => ['nullable', 'string', 'in:android,ios'],
            'os_version' => ['nullable', 'string', 'max:60'],
            'device' => ['nullable', 'string', 'max:80'],
            'screen' => ['nullable', 'string', 'max:80'],
        ];
    }
}
