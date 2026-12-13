<?php

namespace Database\Factories;

use App\Enums\ConsentStatus;
use App\Models\PatientNotificationConsent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientNotificationConsent>
 */
class PatientNotificationConsentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel' => 'whatsapp',
            'status' => ConsentStatus::OptedIn,
            'source' => 'clinic_staff',
            'recorded_at' => now(),
        ];
    }
}
