<?php

namespace App\Http\Requests\Clinic;

use App\Enums\UserRole;
use App\Services\Staff\StaffService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->filled('mobile')) {
            $merge['mobile'] = preg_replace('/[\s\-()]/', '', (string) $this->input('mobile'));
        }

        if ($this->has('is_active')) {
            $merge['is_active'] = $this->boolean('is_active');
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Web uses {staff}, the API uses {id}.
        $id = $this->route('staff') ?? $this->route('id');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($id)],
            'mobile' => ['nullable', 'string', 'regex:/^\+?[0-9]{10,15}$/', Rule::unique('users', 'mobile')->ignore($id)],
            'password' => ['nullable', 'string', Password::defaults()],
            'role' => ['sometimes', 'required', Rule::in(array_map(fn (UserRole $role): string => $role->value, StaffService::LISTED_ROLES))],
            'is_active' => ['boolean'],
        ];
    }
}
