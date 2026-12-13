<?php

namespace Database\Factories;

use App\Enums\NotificationEvent;
use App\Models\WhatsAppTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WhatsAppTemplate>
 */
class WhatsAppTemplateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event' => NotificationEvent::AppointmentConfirmation,
            'template_name' => 'clinic_appointment_confirmation',
            'language' => 'en',
            'body' => NotificationEvent::AppointmentConfirmation->defaultBody(),
            'status' => 'approved',
        ];
    }
}
