<?php

namespace Database\Factories;

use App\Models\SupportTicket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportTicket>
 */
class SupportTicketFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ticket_no' => 'TKT-'.fake()->unique()->numerify('9####'),
            'subject' => fake()->sentence(4),
            'body' => fake()->paragraph(),
            'priority' => fake()->randomElement(array_keys(SupportTicket::PRIORITIES)),
            'status' => SupportTicket::STATUS_OPEN,
            'category' => fake()->randomElement(['billing', 'technical', 'general']),
        ];
    }
}
