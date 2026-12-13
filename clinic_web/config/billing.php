<?php

/*
|--------------------------------------------------------------------------
| SaaS billing defaults
|--------------------------------------------------------------------------
|
| Defaults for subscription billing. The Super Admin can override the GST
| rate, invoice prefix, grace period and seller details from
| Settings > Billing (stored in system_settings, group "billing").
|
*/

return [
    // GST charged on top of plan prices (0 = prices are final).
    'gst_percent' => (float) env('BILLING_GST_PERCENT', 0),

    // Days of continued access after a paid period ends, to allow renewal.
    'grace_days' => (int) env('BILLING_GRACE_DAYS', 3),

    // Send a renewal reminder when this many days (or fewer) are left.
    'reminder_days' => [7, 3, 1],

    'invoice_prefix' => env('BILLING_INVOICE_PREFIX', 'SINV'),

    'seller' => [
        'name' => env('BILLING_SELLER_NAME'),
        'gstin' => env('BILLING_SELLER_GSTIN'),
        'address' => env('BILLING_SELLER_ADDRESS'),
        'email' => env('BILLING_SELLER_EMAIL'),
    ],
];
