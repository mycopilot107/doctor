<?php

namespace App\Console\Commands;

use App\Notifications\SystemAlertNotification;
use App\Services\Monitoring\HealthCheckService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

class MonitorCheckCommand extends Command
{
    protected $signature = 'monitor:check';

    protected $description = 'Run health checks and alert (log + e-mail) on failures and recoveries';

    public function handle(HealthCheckService $health): int
    {
        $results = $health->run();
        $failing = collect($results)->filter(fn (array $result): bool => $result['status'] === 'fail');

        foreach ($results as $name => $result) {
            $this->line(sprintf('%-13s %-5s %s', $name, strtoupper($result['status']), $result['message']));
        }

        $previouslyFailing = Cache::get('monitor:failing', []);
        $recovered = array_values(array_diff($previouslyFailing, $failing->keys()->all()));
        Cache::forever('monitor:failing', $failing->keys()->all());

        $toAlert = $failing->filter(
            fn (array $result, string $name): bool => Cache::add(
                "monitor:alerted:{$name}",
                true,
                now()->addMinutes((int) config('monitoring.alert_cooldown_minutes')),
            ),
        );

        if ($toAlert->isNotEmpty()) {
            Log::error('Health check failing', ['checks' => $toAlert->all()]);
        }

        foreach ($recovered as $name) {
            Cache::forget("monitor:alerted:{$name}");
            Log::warning('Health check recovered', ['check' => $name]);
        }

        $this->sendEmail($toAlert->all(), $recovered);

        return $failing->isEmpty() ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Sent synchronously: the queue itself may be what is broken.
     *
     * @param  array<string, array{status: string, message: string}>  $failing
     * @param  array<int, string>  $recovered
     */
    private function sendEmail(array $failing, array $recovered): void
    {
        $email = config('monitoring.alert_email');

        if (blank($email) || ($failing === [] && $recovered === [])) {
            return;
        }

        try {
            Notification::route('mail', $email)->notifyNow(new SystemAlertNotification($failing, $recovered));
        } catch (Throwable $exception) {
            Log::critical('Could not send the health alert e-mail', ['error' => $exception->getMessage()]);
        }
    }
}
