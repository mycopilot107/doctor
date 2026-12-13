<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

class PermissionSeeder extends Seeder
{
    /**
     * @var array<string, array<string, string>>
     */
    private const PERMISSIONS = [
        'patients' => [
            'patients.view' => 'View patients',
            'patients.create' => 'Register patients',
            'patients.update' => 'Edit patients',
            'patients.delete' => 'Delete patients',
        ],
        'appointments' => [
            'appointments.view' => 'View appointments',
            'appointments.create' => 'Book appointments',
            'appointments.update' => 'Reschedule appointments',
            'appointments.cancel' => 'Cancel appointments',
        ],
        'consultations' => [
            'consultations.view' => 'View consultations',
            'consultations.create' => 'Record consultations',
            'consultations.update' => 'Edit consultations',
        ],
        'prescriptions' => [
            'prescriptions.view' => 'View prescriptions',
            'prescriptions.create' => 'Write prescriptions',
        ],
        'billing' => [
            'billing.view' => 'View invoices',
            'billing.create' => 'Create invoices',
            'billing.refund' => 'Issue refunds',
        ],
        'reports' => [
            'reports.view' => 'View reports',
        ],
        'staff' => [
            'staff.view' => 'View staff',
            'staff.manage' => 'Manage staff',
        ],
        'settings' => [
            'settings.manage' => 'Manage clinic settings',
        ],
        'notifications' => [
            'notifications.settings' => 'Manage notification settings and templates',
            'notifications.view' => 'View WhatsApp message log',
            'notifications.send' => 'Retry failed WhatsApp messages',
            'consent.view' => 'View patient messaging consent',
            'consent.manage' => 'Record patient messaging consent',
        ],
    ];

    /**
     * Default grants for each clinic role. '*' grants everything.
     *
     * @var array<string, array<int, string>>
     */
    private const ROLE_GRANTS = [
        'clinic_owner' => ['*'],
        'doctor' => [
            'patients.view', 'patients.update',
            'appointments.view',
            'consultations.view', 'consultations.create', 'consultations.update',
            'prescriptions.view', 'prescriptions.create',
            'reports.view',
            'notifications.view', 'consent.view', 'consent.manage',
        ],
        'receptionist' => [
            'patients.view', 'patients.create', 'patients.update',
            'appointments.view', 'appointments.create', 'appointments.update', 'appointments.cancel',
            'billing.view', 'billing.create',
            'notifications.view', 'notifications.send', 'consent.view', 'consent.manage',
        ],
        'clinic_assistant' => [
            'patients.view', 'patients.create',
            'appointments.view', 'appointments.create',
            'consent.view',
        ],
    ];

    public function run(): void
    {
        $ids = [];

        foreach (self::PERMISSIONS as $group => $permissions) {
            foreach ($permissions as $name => $label) {
                $permission = Permission::updateOrCreate(
                    ['name' => $name],
                    ['label' => $label, 'group' => $group],
                );

                $ids[$name] = $permission->id;
            }
        }

        foreach (self::ROLE_GRANTS as $roleSlug => $grants) {
            $role = Role::where('slug', $roleSlug)->first();

            if ($role === null) {
                continue;
            }

            $names = $grants === ['*'] ? array_keys($ids) : $grants;

            foreach ($names as $name) {
                if (! isset($ids[$name])) {
                    continue;
                }

                RolePermission::firstOrCreate([
                    'role_id' => $role->id,
                    'permission_id' => $ids[$name],
                ]);
            }

            Cache::forget(User::permissionCacheKey($roleSlug));
        }
    }
}
