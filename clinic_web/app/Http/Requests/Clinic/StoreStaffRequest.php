<?php

namespace App\Http\Requests\Clinic;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Staff\StaffService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked before validation so non-owners get 403, not 422.
        return $this->user()?->can('create', User::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->filled('mobile')) {
            $merge['mobile'] = preg_replace('/[\s\-()]/', '', (string) $this->input('mobile'));
        }

        $merge['is_active'] = $this->has('is_active') ? $this->boolean('is_active') : true;

        $this->merge($merge);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'mobile' => ['nullable', 'string', 'regex:/^\+?[0-9]{10,15}$/', 'unique:users,mobile'],
            'password' => ['required', 'string', Password::defaults()],
            'role' => ['required', Rule::in(array_map(fn (UserRole $role): string => $role->value, StaffService::LISTED_ROLES))],
            'is_active' => ['boolean'],
        ];
    }
}
