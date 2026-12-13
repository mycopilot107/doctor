<?php

namespace App\Console\Commands;

use Closure;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Deletes operational data past its retention period (config/retention.php).
 * Clinical records are deliberately out of scope.
 */
class PruneRetainedDataCommand extends Command
{
    protected $signature = 'data:prune {--dry-run : Only report what would be deleted}';

    protected $description = 'Delete expired OTPs, old message logs, stale device tokens, read notifications and old audit logs';

    private const CHUNK = 1000;

    public function handle(): int
    {
        $retention = config('retention');

        /** @var array<string, Closure(): Builder> $targets */
        $targets = [
            'otps' => fn (): Builder => DB::table('otps')->where(fn (Builder $query) => $query
                ->where('expires_at', '<', now()->subHours($retention['otp_hours']))
                ->orWhere('consumed_at', '<', now()->subHours($retention['otp_hours']))),
            'whatsapp_messages' => fn (): Builder => DB::table('whatsapp_messages')
                ->where('created_at', '<', now()->subDays($retention['message_log_days'])),
            'device_tokens' => fn (): Builder => DB::table('device_tokens')
                ->where(fn (Builder $query) => $query
                    ->where('last_used_at', '<', now()->subDays($retention['device_token_days']))
                    ->orWhere(fn (Builder $query) => $query
                        ->whereNull('last_used_at')
                        ->where('updated_at', '<', now()->subDays($retention['device_token_days'])))),
            'notifications' => fn (): Builder => DB::table('notifications')
                ->whereNotNull('read_at')
                ->where('read_at', '<', now()->subDays($retention['read_notification_days'])),
            'audit_logs' => fn (): Builder => DB::table('audit_logs')
                ->where('created_at', '<', now()->subDays($retention['audit_log_days'])),
        ];

        $deleted = [];

        foreach ($targets as $table => $query) {
            $deleted[$table] = $this->option('dry-run') ? $query()->count() : $this->deleteInChunks($query);
            $this->line(sprintf('%-18s %d', $table, $deleted[$table]));
        }

        if (! $this->option('dry-run')) {
            $this->call('queue:prune-failed', ['--hours' => $retention['failed_job_hours']]);
            Log::info('Retention pruning finished', $deleted);
        }

        return self::SUCCESS;
    }

    /**
     * Small batches keep row locks short on busy tables.
     *
     * @param  Closure(): Builder  $query
     */
    private function deleteInChunks(Closure $query): int
    {
        $total = 0;

        do {
            $ids = $query()->orderBy('id')->limit(self::CHUNK)->pluck('id');

            if ($ids->isNotEmpty()) {
                $total += $query()->whereIn('id', $ids)->delete();
            }
        } while ($ids->count() === self::CHUNK);

        return $total;
    }
}
