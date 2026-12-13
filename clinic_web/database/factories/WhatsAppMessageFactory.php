<?php

namespace Database\Factories;

use App\Enums\NotificationEvent;
use App\Enums\WhatsAppMessageStatus;
use App\Models\WhatsAppMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WhatsAppMessage>
 */
class WhatsAppMessageFactory extends Factory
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
            'recipient' => '919876543210',
            'status' => WhatsAppMessageStatus::Queued,
            'queued_at' => now(),
        ];
    }
}
