<?php

namespace Database\Factories;

use App\Models\ClinicNotificationSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClinicNotificationSetting>
 */
class ClinicNotificationSettingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'whatsapp_enabled' => true,
            'push_enabled' => true,
            'appointment_reminder_hours' => 24,
            'followup_reminder_days' => 1,
        ];
    }
}
