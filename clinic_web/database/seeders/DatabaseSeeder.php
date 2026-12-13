<?php

namespace Database\Seeders;

use App\Enums\ClinicStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            PlanSeeder::class,
            CmsPageSeeder::class,
        ]);

        User::updateOrCreate(
            ['email' => 'admin@clinic.test'],
            [
                'name' => 'Super Admin',
                'password' => 'password',
                'role' => UserRole::SuperAdmin,
                'clinic_id' => null,
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $clinic = Clinic::updateOrCreate(
            ['slug' => 'demo-clinic'],
            [
                'name' => 'Demo Clinic',
                'phone' => '9000000000',
                'email' => 'contact@demo.clinic',
                'address' => '1 Demo Street, Sample City',
                'status' => ClinicStatus::Active,
            ],
        );

        $members = [
            ['owner@demo.clinic', 'Demo Owner', '9000000001', UserRole::ClinicOwner],
            ['doctor@demo.clinic', 'Dr. Demo Doctor', '9000000002', UserRole::Doctor],
            ['reception@demo.clinic', 'Demo Receptionist', '9000000003', UserRole::Receptionist],
        ];

        // Demo clinic gets an active Professional subscription.
        $plan = Plan::where('slug', 'premium')->firstOrFail();

        Subscription::withoutGlobalScopes()->updateOrCreate(
            ['clinic_id' => $clinic->id, 'status' => SubscriptionStatus::Active],
            [
                'plan_id' => $plan->id,
                'starts_at' => now(),
                'ends_at' => now()->addYear(),
            ],
        );

        foreach ($members as [$email, $name, $mobile, $role]) {
            User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'mobile' => $mobile,
                    'password' => 'password',
                    'role' => $role,
                    'clinic_id' => $clinic->id,
                    'is_active' => true,
                    'email_verified_at' => now(),
                    'mobile_verified_at' => now(),
                ],
            );
        }
    }
}
