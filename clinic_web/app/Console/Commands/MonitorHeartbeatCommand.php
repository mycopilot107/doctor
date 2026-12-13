<?php

namespace App\Console\Commands;

use App\Services\Monitoring\HealthCheckService;
use Illuminate\Console\Command;

class MonitorHeartbeatCommand extends Command
{
    protected $signature = 'monitor:heartbeat';

    protected $description = 'Record that the scheduler is running (checked by monitor:check and /api/health)';

    public function handle(HealthCheckService $health): int
    {
        $health->recordHeartbeat();

        return self::SUCCESS;
    }
}
