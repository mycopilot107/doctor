<?php

namespace App\Console\Commands;

use App\Services\Subscription\SubscriptionLifecycleService;
use Illuminate\Console\Command;

class ProcessSubscriptionExpiryCommand extends Command
{
    protected $signature = 'subscriptions:process-expiry';

    protected $description = 'Start the grace period for ended subscriptions and expire those past it';

    public function handle(SubscriptionLifecycleService $lifecycle): int
    {
        $result = $lifecycle->processExpiries();

        $this->info("{$result['grace']} subscription(s) moved to grace, {$result['expired']} expired.");

        return self::SUCCESS;
    }
}
