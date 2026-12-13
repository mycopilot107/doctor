<?php

namespace Database\Seeders;

use App\Enums\PlanFeature;
use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    /**
     * Default plans. Prices and limits are only starting points: the Super
     * Admin can change every one of them from Plans (null limit = unlimited).
     *
     * @var array<int, array<string, mixed>>
     */
    private const PLANS = [
        [
            'name' => 'Starter',
            'slug' => 'starter',
            'description' => 'For a single-doctor clinic getting started.',
            'price_monthly' => '999.00',
            'price_yearly' => '9990.00',
            'max_doctors' => 1,
            'max_staff' => 0,
            'max_users' => 2,
            'max_patients' => 1000,
            'max_storage_mb' => null,
            'capabilities' => [PlanFeature::Prescriptions],
            'features' => [
                '1 doctor',
                'Basic patient management',
                'Appointment management',
                'Digital prescriptions',
            ],
        ],
        [
            'name' => 'Professional',
            'slug' => 'professional',
            'description' => 'For growing clinics with a small team.',
            'price_monthly' => '2499.00',
            'price_yearly' => '24990.00',
            'max_doctors' => 3,
            'max_staff' => 5,
            'max_users' => 9,
            'max_patients' => null,
            'max_storage_mb' => null,
            'capabilities' => [
                PlanFeature::Prescriptions,
                PlanFeature::StaffManagement,
                PlanFeature::WhatsAppReminders,
                PlanFeature::Billing,
                PlanFeature::Reports,
            ],
            'features' => [
                'Up to 3 doctors',
                'Staff management',
                'WhatsApp reminders',
                'Reports',
                'Billing',
            ],
        ],
        [
            'name' => 'Premium',
            'slug' => 'premium',
            'description' => 'For multi-doctor clinics that need everything.',
            'price_monthly' => '4999.00',
            'price_yearly' => '49990.00',
            'max_doctors' => 10,
            'max_staff' => 20,
            'max_users' => 31,
            'max_patients' => null,
            'max_storage_mb' => 5120,
            'capabilities' => [
                PlanFeature::Prescriptions,
                PlanFeature::StaffManagement,
                PlanFeature::WhatsAppReminders,
                PlanFeature::Billing,
                PlanFeature::Reports,
                PlanFeature::AdvancedReports,
                PlanFeature::AdvancedClinicFeatures,
            ],
            'features' => [
                'Up to 10 doctors',
                'Advanced reports',
                'Multiple staff',
                'Advanced clinic features (documents, holidays, doctor leave)',
                'Everything in Professional',
            ],
        ],
    ];

    public function run(): void
    {
        foreach (self::PLANS as $plan) {
            $plan['capabilities'] = array_map(fn (PlanFeature $feature): string => $feature->value, $plan['capabilities']);

            Plan::updateOrCreate(
                ['slug' => $plan['slug']],
                $plan + ['currency' => 'INR', 'is_active' => true, 'is_free' => false],
            );
        }
    }
}
