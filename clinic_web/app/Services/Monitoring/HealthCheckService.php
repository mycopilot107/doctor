<?php

namespace App\Services\Monitoring;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Production health checks shared by GET /api/health and monitor:check.
 * Each check reports "ok", "warn" or "fail" with a short, non-sensitive
 * message; only "fail" makes the endpoint answer 503.
 */
class HealthCheckService
{
    public const HEARTBEAT_KEY = 'monitor:scheduler-heartbeat';

    /**
     * @return array<string, array{status: string, message: string}>
     */
    public function run(): array
    {
        $checks = [
            'database' => fn (): array => $this->database(),
            'cache' => fn (): array => $this->cache(),
            'queue' => fn (): array => $this->queue(),
            'failed_jobs' => fn (): array => $this->failedJobs(),
            'scheduler' => fn (): array => $this->scheduler(),
            'disk' => fn (): array => $this->disk(),
        ];

        if (config('monitoring.expect_backups')) {
            $checks['backup'] = fn (): array => $this->statusFile(
                (string) config('monitoring.backup_status_file'),
                CarbonImmutable::now()->subHours((int) config('monitoring.backup_max_age_hours')),
                'No backup has run yet.',
            );
            $checks['restore_test'] = fn (): array => $this->statusFile(
                (string) config('monitoring.restore_test_status_file'),
                CarbonImmutable::now()->subDays((int) config('monitoring.restore_test_max_age_days')),
                'No restore drill has run yet.',
            );
        }

        $results = [];

        foreach ($checks as $name => $check) {
            try {
                $results[$name] = $check();
            } catch (Throwable $exception) {
                $results[$name] = $this->result('fail', class_basename($exception).' while checking '.$name.'.');
            }
        }

        return $results;
    }

    /**
     * @param  array<string, array{status: string, message: string}>  $results
     */
    public function isHealthy(array $results): bool
    {
        return collect($results)->doesntContain(fn (array $result): bool => $result['status'] === 'fail');
    }

    public function recordHeartbeat(): void
    {
        Cache::forever(self::HEARTBEAT_KEY, now()->toIso8601String());
    }

    /**
     * @return array{status: string, message: string}
     */
    private function database(): array
    {
        $started = microtime(true);
        DB::select('select 1');
        $milliseconds = (int) round((microtime(true) - $started) * 1000);

        return $this->result($milliseconds > 500 ? 'warn' : 'ok', "Query took {$milliseconds} ms.");
    }

    /**
     * @return array{status: string, message: string}
     */
    private function cache(): array
    {
        $key = 'monitor:cache-probe';
        $value = (string) random_int(1, PHP_INT_MAX);

        Cache::put($key, $value, 60);
        $readBack = Cache::get($key);
        Cache::forget($key);

        return $readBack === $value
            ? $this->result('ok', 'Read/write OK.')
            : $this->result('fail', 'Cache did not return the written value.');
    }

    /**
     * @return array{status: string, message: string}
     */
    private function queue(): array
    {
        if (config('queue.default') === 'sync') {
            return $this->result('warn', 'QUEUE_CONNECTION=sync: jobs run inside web requests.');
        }

        $pending = Queue::size();
        $max = (int) config('monitoring.queue_backlog_max');

        return $pending > $max
            ? $this->result('fail', "{$pending} jobs waiting (limit {$max}); are the workers running?")
            : $this->result('ok', "{$pending} jobs waiting.");
    }

    /**
     * @return array{status: string, message: string}
     */
    private function failedJobs(): array
    {
        $table = (string) config('queue.failed.table', 'failed_jobs');

        if (! Schema::hasTable($table)) {
            return $this->result('ok', 'No failed jobs table.');
        }

        $recent = DB::table($table)->where('failed_at', '>=', now()->subDay())->count();
        $max = (int) config('monitoring.failed_jobs_max_24h');

        return $this->result($recent > $max ? 'fail' : ($recent > 0 ? 'warn' : 'ok'), "{$recent} failed in the last 24 h.");
    }

    /**
     * @return array{status: string, message: string}
     */
    private function scheduler(): array
    {
        $lastRun = Cache::get(self::HEARTBEAT_KEY);

        if ($lastRun === null) {
            return $this->result('fail', 'The scheduler has never run; is the cron entry installed?');
        }

        $minutes = (int) CarbonImmutable::parse($lastRun)->diffInMinutes(now(), true);
        $max = (int) config('monitoring.scheduler_max_silence_minutes');

        return $minutes > $max
            ? $this->result('fail', "Last scheduler run {$minutes} minutes ago.")
            : $this->result('ok', "Last scheduler run {$minutes} minutes ago.");
    }

    /**
     * @return array{status: string, message: string}
     */
    private function disk(): array
    {
        $path = storage_path();
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);

        if (! $total || $free === false) {
            return $this->result('warn', 'Disk usage unavailable.');
        }

        $freePercent = (int) floor($free / $total * 100);
        $min = (int) config('monitoring.disk_min_free_percent');

        return $freePercent < $min
            ? $this->result('fail', "{$freePercent}% free (minimum {$min}%).")
            : $this->result('ok', "{$freePercent}% free.");
    }

    /**
     * Status JSON written by the backup and restore-drill scripts.
     *
     * @return array{status: string, message: string}
     */
    private function statusFile(string $path, CarbonImmutable $notBefore, string $missingMessage): array
    {
        if (! is_file($path)) {
            return $this->result('fail', $missingMessage);
        }

        /** @var array{ok?: bool, finished_at?: string, message?: string}|null $status */
        $status = json_decode((string) file_get_contents($path), true);

        if (! is_array($status) || ! isset($status['finished_at'])) {
            return $this->result('fail', 'Status file is unreadable.');
        }

        $finishedAt = CarbonImmutable::parse($status['finished_at']);
        $summary = ($status['message'] ?? '').' ('.$finishedAt->diffForHumans().')';

        if (($status['ok'] ?? false) !== true) {
            return $this->result('fail', 'Last run failed: '.$summary);
        }

        if ($finishedAt->lessThan($notBefore)) {
            return $this->result('fail', 'Overdue. Last success: '.$summary);
        }

        return $this->result('ok', $summary);
    }

    /**
     * @return array{status: string, message: string}
     */
    private function result(string $status, string $message): array
    {
        return ['status' => $status, 'message' => $message];
    }
}
