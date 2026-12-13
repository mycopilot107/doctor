<?php

namespace Database\Factories;

use App\Models\SubscriptionInvoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionInvoice>
 */
class SubscriptionInvoiceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_no' => 'SINV-2026-'.fake()->unique()->numerify('#####'),
            'plan_name' => 'Professional',
            'billing_cycle' => 'monthly',
            'description' => 'Professional plan (monthly)',
            'subtotal' => '2499.00',
            'credit' => '0.00',
            'tax_percent' => '18.00',
            'tax' => '449.82',
            'total' => '2948.82',
            'currency' => 'INR',
            'issued_at' => now(),
        ];
    }
}
