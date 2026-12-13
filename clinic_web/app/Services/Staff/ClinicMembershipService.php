<?php

namespace App\Services\Staff;

use App\Models\ClinicUser;
use App\Models\Role;
use App\Models\User;
use App\Support\TenantContext;
use RuntimeException;

/**
 * Keeps the clinic_users membership row in step with a clinic login.
 */
class ClinicMembershipService
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * Create (or restore) the membership and align its role / active flag.
     */
    public function sync(User $user): ClinicUser
    {
        $clinicId = $this->tenant->id() ?? throw new RuntimeException('No clinic in the current context.');

        $membership = ClinicUser::withTrashed()->firstOrNew([
            'clinic_id' => $clinicId,
            'user_id' => $user->id,
        ]);

        if ($membership->trashed()) {
            $membership->restore();
        }

        $membership->fill([
            'role_id' => Role::query()->where('slug', $user->role->value)->value('id'),
            'is_active' => $user->is_active,
            'is_primary' => $membership->exists ? $membership->is_primary : false,
            'joined_at' => $membership->joined_at ?? now(),
        ])->save();

        return $membership;
    }
}
