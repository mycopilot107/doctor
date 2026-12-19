<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Legal Page Details
    |--------------------------------------------------------------------------
    |
    | Substituted into the published CMS pages (privacy policy, terms, data
    | retention) wherever the matching {placeholder} appears, so the text can
    | be edited in Super Admin > CMS while these facts stay in one place.
    | Blank values fall back to the bracketed reminders below.
    |
    */

    'company_name' => env('LEGAL_COMPANY_NAME') ?: env('APP_NAME', 'Best Clinic System'),

    'company_address' => env('LEGAL_COMPANY_ADDRESS') ?: '[Registered office address]',

    'support_email' => env('LEGAL_SUPPORT_EMAIL') ?: env('MAIL_FROM_ADDRESS', 'support@example.com'),

    'grievance_officer_name' => env('LEGAL_GRIEVANCE_OFFICER_NAME') ?: '[Grievance Officer name]',

    'grievance_officer_email' => env('LEGAL_GRIEVANCE_OFFICER_EMAIL') ?: (env('LEGAL_SUPPORT_EMAIL') ?: 'grievance@example.com'),

    'jurisdiction_city' => env('LEGAL_JURISDICTION_CITY') ?: '[City]',

    'data_location' => env('LEGAL_DATA_LOCATION') ?: 'India',

    'effective_date' => env('LEGAL_EFFECTIVE_DATE') ?: '1 December 2026',

    /*
    | Public URL path => CMS page slug.
    */

    'pages' => [
        'privacy-policy' => 'privacy-policy',
        'terms' => 'terms',
        'data-retention' => 'data-retention',
    ],

];
