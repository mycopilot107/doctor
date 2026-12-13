<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Health Endpoint
    |--------------------------------------------------------------------------
    |
    | GET /api/health runs every check below. It answers 404 unless the
    | caller sends this token (?token= or X-Health-Token), so uptime monitors
    | can use it without exposing internals publicly. Plain liveness without
    | a token stays available at /up.
    |
    */

    'token' => env('HEALTH_CHECK_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Alerts
    |--------------------------------------------------------------------------
    |
    | monitor:check runs every five minutes. Failing checks are logged at
    | "error" (sent to Slack when LOG_STACK includes slack) and e-mailed to
    | this address, at most once per check per hour, plus a recovery notice.
    |
    */

    'alert_email' => env('MONITOR_ALERT_EMAIL'),

    'alert_cooldown_minutes' => (int) env('MONITOR_ALERT_COOLDOWN_MINUTES', 60),

    /*
    |--------------------------------------------------------------------------
    | Thresholds
    |--------------------------------------------------------------------------
    */

    'queue_backlog_max' => (int) env('MONITOR_QUEUE_BACKLOG_MAX', 200),

    'failed_jobs_max_24h' => (int) env('MONITOR_FAILED_JOBS_MAX_24H', 20),

    'scheduler_max_silence_minutes' => (int) env('MONITOR_SCHEDULER_MAX_SILENCE_MINUTES', 5),

    'disk_min_free_percent' => (int) env('MONITOR_DISK_MIN_FREE_PERCENT', 10),

    // Status files written by deploy/scripts/backup.sh and test-restore.sh.
    'backup_status_file' => storage_path('app/monitoring/backup.json'),

    'backup_max_age_hours' => (int) env('MONITOR_BACKUP_MAX_AGE_HOURS', 26),

    'restore_test_status_file' => storage_path('app/monitoring/restore-test.json'),

    'restore_test_max_age_days' => (int) env('MONITOR_RESTORE_TEST_MAX_AGE_DAYS', 8),

    // Backup checks only apply where backups are expected to run.
    'expect_backups' => (bool) env('MONITOR_EXPECT_BACKUPS', env('APP_ENV') === 'production'),

];
