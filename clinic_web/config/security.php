<?php

return [

    /*
    |--------------------------------------------------------------------------
    | API Rate Limit
    |--------------------------------------------------------------------------
    |
    | Requests per minute allowed for each authenticated API user (or IP
    | address for guests) on the mobile API.
    |
    */

    'api_rate_limit' => (int) env('API_RATE_LIMIT', 120),

    /*
    |--------------------------------------------------------------------------
    | OTP Verification Attempts
    |--------------------------------------------------------------------------
    |
    | Wrong codes accepted before an OTP is burned and a new one is required.
    |
    */

    'otp_max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),

    /*
    |--------------------------------------------------------------------------
    | Security Headers
    |--------------------------------------------------------------------------
    |
    | HSTS is only sent over HTTPS. Enable once the domain is HTTPS-only.
    |
    */

    'hsts' => (bool) env('SECURITY_HSTS', false),

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Comma-separated proxy IPs/CIDRs (or "*") whose X-Forwarded-* headers
    | are trusted, e.g. a load balancer or Cloudflare in front of Nginx.
    | Leave empty when Nginx terminates TLS directly on this server.
    |
    */

    'trusted_proxies' => env('TRUSTED_PROXIES'),

];
