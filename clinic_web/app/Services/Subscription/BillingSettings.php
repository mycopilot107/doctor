<?php

namespace App\Services\Subscription;

use App\Models\SystemSetting;

/**
 * Billing configuration: Super Admin settings (system_settings, group
 * "billing") layered over the defaults in config/billing.php.
 */
class BillingSettings
{
    /**
     * @return array<string, string|null>
     */
    private function stored(): array
    {
        return SystemSetting::valuesForGroup('billing');
    }

    public function gstPercent(): float
    {
        $value = $this->stored()['gst_percent'] ?? null;

        return $value === null || $value === '' ? (float) config('billing.gst_percent') : (float) $value;
    }

    public function graceDays(): int
    {
        $value = $this->stored()['grace_days'] ?? null;

        return max(0, $value === null || $value === '' ? (int) config('billing.grace_days') : (int) $value);
    }

    public function invoicePrefix(): string
    {
        $value = $this->stored()['invoice_prefix'] ?? null;

        return filled($value) ? (string) $value : (string) config('billing.invoice_prefix', 'SINV');
    }

    /**
     * @return array<int, int> Descending, e.g. [7, 3, 1]
     */
    public function reminderDays(): array
    {
        $days = array_values(array_unique(array_map('intval', (array) config('billing.reminder_days', [7, 3, 1]))));
        rsort($days);

        return $days;
    }

    /**
     * @return array{name: string, gstin: ?string, address: ?string, email: ?string}
     */
    public function seller(): array
    {
        $stored = $this->stored() + SystemSetting::valuesForGroup('general');
        $defaults = (array) config('billing.seller', []);

        return [
            'name' => (string) (($stored['seller_name'] ?? null) ?: ($defaults['name'] ?? null) ?: config('app.name')),
            'gstin' => ($stored['seller_gstin'] ?? null) ?: ($defaults['gstin'] ?? null),
            'address' => ($stored['seller_address'] ?? null) ?: ($defaults['address'] ?? null),
            'email' => ($stored['support_email'] ?? null) ?: ($defaults['email'] ?? null),
        ];
    }
}
