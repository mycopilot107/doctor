<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SystemAlertNotification;
use App\Services\Monitoring\HealthCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * /api/health, scheduler heartbeat, monitor:check alerting and the mobile
 * crash-report endpoint.
 */
class ProductionMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private string $statusDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->statusDirectory = sys_get_temp_dir().'/clinic-monitoring-'.uniqid();
        mkdir($this->statusDirectory);

        config([
            'monitoring.token' => 'health-secret',
            'monitoring.alert_email' => 'ops@example.com',
            'monitoring.disk_min_free_percent' => 0,
            'monitoring.expect_backups' => false,
            'monitoring.backup_status_file' => $this->statusDirectory.'/backup.json',
            'monitoring.restore_test_status_file' => $this->statusDirectory.'/restore-test.json',
        ]);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->statusDirectory.'/*.json') ?: []);
        rmdir($this->statusDirectory);

        parent::tearDown();
    }

    public function test_health_endpoint_is_hidden_without_a_valid_token(): void
    {
        $this->getJson('/api/health')->assertNotFound();
        $this->getJson('/api/health?token=wrong')->assertNotFound();

        config(['monitoring.token' => null]);
        $this->getJson('/api/health?token=')->assertNotFound();
    }

    public function test_health_endpoint_reports_ok_when_the_scheduler_is_running(): void
    {
        $this->artisan('monitor:heartbeat')->assertSuccessful();

        $this->getJson('/api/health', ['X-Health-Token' => 'health-secret'])
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonPath('checks.cache.status', 'ok')
            ->assertJsonPath('checks.scheduler.status', 'ok')
            ->assertJsonPath('checks.disk.status', 'ok')
            ->assertJsonMissingPath('checks.backup');
    }

    public function test_health_endpoint_fails_when_the_scheduler_has_stopped(): void
    {
        $this->getJson('/api/health?token=health-secret')
            ->assertStatus(503)
            ->assertJsonPath('status', 'fail')
            ->assertJsonPath('checks.scheduler.status', 'fail');

        $this->travel(10)->minutes();
        app(HealthCheckService::class)->recordHeartbeat();
        $this->travel(6)->minutes();

        $this->getJson('/api/health?token=health-secret')
            ->assertStatus(503)
            ->assertJsonPath('checks.scheduler.status', 'fail');
    }

    public function test_backup_checks_require_a_recent_successful_backup_and_restore_drill(): void
    {
        config(['monitoring.expect_backups' => true]);
        app(HealthCheckService::class)->recordHeartbeat();

        $this->getJson('/api/health?token=health-secret')
            ->assertStatus(503)
            ->assertJsonPath('checks.backup.status', 'fail')
            ->assertJsonPath('checks.restore_test.status', 'fail');

        $this->writeStatus('backup.json', true, now()->subHours(2));
        $this->writeStatus('restore-test.json', true, now()->subDays(3));

        $this->getJson('/api/health?token=health-secret')
            ->assertOk()
            ->assertJsonPath('checks.backup.status', 'ok')
            ->assertJsonPath('checks.restore_test.status', 'ok');

        $this->writeStatus('backup.json', true, now()->subHours(30));
        $this->writeStatus('restore-test.json', false, now()->subDay());

        $this->getJson('/api/health?token=health-secret')
            ->assertStatus(503)
            ->assertJsonPath('checks.backup.status', 'fail')
            ->assertJsonPath('checks.restore_test.status', 'fail');
    }

    public function test_monitor_check_alerts_once_per_cooldown_and_reports_recovery(): void
    {
        Notification::fake();

        $this->artisan('monitor:check')->assertFailed();
        $this->artisan('monitor:check')->assertFailed();

        Notification::assertSentOnDemandTimes(SystemAlertNotification::class, 1);
        Notification::assertSentOnDemand(
            SystemAlertNotification::class,
            fn (SystemAlertNotification $notification, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'ops@example.com'
                && array_keys($notification->failing) === ['scheduler'],
        );

        $this->artisan('monitor:heartbeat')->assertSuccessful();
        $this->artisan('monitor:check')->assertSuccessful();

        Notification::assertSentOnDemandTimes(SystemAlertNotification::class, 2);
        Notification::assertSentOnDemand(
            SystemAlertNotification::class,
            fn (SystemAlertNotification $notification): bool => $notification->failing === []
                && $notification->recovered === ['scheduler'],
        );
    }

    public function test_mobile_app_can_report_crashes_without_logging_in(): void
    {
        Log::shouldReceive('log')->once()->withArgs(fn (string $level, string $message, array $context): bool => $level === 'error'
            && $message === 'Mobile app error: Null check operator used on a null value'
            && $context['source'] === 'mobile'
            && $context['user_id'] === null
            && $context['app_version'] === '1.0.0+1');

        $this->postJson('/api/v1/client-errors', [
            'message' => 'Null check operator used on a null value',
            'stack' => '#0 main (package:clinic_mobile/main.dart:10)',
            'fatal' => true,
            'app_version' => '1.0.0+1',
            'platform' => 'android',
        ])->assertStatus(202);
    }

    public function test_crash_reports_attach_the_signed_in_user_and_are_validated(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        Log::shouldReceive('log')->once()->withArgs(fn (string $level, string $message, array $context): bool => $level === 'warning'
            && $context['user_id'] === $user->id);

        $this->postJson('/api/v1/client-errors', ['message' => 'Socket timeout'])->assertStatus(202);

        $this->postJson('/api/v1/client-errors', ['message' => str_repeat('x', 1001), 'platform' => 'windows'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['message', 'platform']);
    }

    private function writeStatus(string $file, bool $ok, \DateTimeInterface $finishedAt): void
    {
        file_put_contents($this->statusDirectory.'/'.$file, json_encode([
            'ok' => $ok,
            'finished_at' => $finishedAt->format(DATE_ATOM),
            'message' => $ok ? 'Completed' : 'Row counts differ',
        ]));
    }
}
