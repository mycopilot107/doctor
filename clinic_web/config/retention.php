<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Data Retention
    |--------------------------------------------------------------------------
    |
    | Applied daily by data:prune. Only operational data is pruned here.
    | Clinical records (patients, consultations, prescriptions, documents,
    | invoices) are never deleted automatically: the clinic, as the data
    | fiduciary, must keep them for the legally required period (at least
    | three years under the IMC regulations) and delete them on request.
    |
    */

    // Expired or used one-time passwords.
    'otp_hours' => (int) env('RETENTION_OTP_HOURS', 24),

    // WhatsApp delivery logs (recipient number and non-clinical message text).
    'message_log_days' => (int) env('RETENTION_MESSAGE_LOG_DAYS', 365),

    // Push tokens of devices that have not been used for this long.
    'device_token_days' => (int) env('RETENTION_DEVICE_TOKEN_DAYS', 180),

    // Read in-app notifications.
    'read_notification_days' => (int) env('RETENTION_READ_NOTIFICATION_DAYS', 180),

    // Security / activity audit trail.
    'audit_log_days' => (int) env('RETENTION_AUDIT_LOG_DAYS', 1095),

    // Failed queue jobs (payloads may reference record IDs).
    'failed_job_hours' => (int) env('RETENTION_FAILED_JOB_HOURS', 720),

];
