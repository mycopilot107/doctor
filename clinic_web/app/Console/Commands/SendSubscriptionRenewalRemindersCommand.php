<?php

namespace App\Console\Commands;

use App\Services\Subscription\SubscriptionLifecycleService;
use Illuminate\Console\Command;

class SendSubscriptionRenewalRemindersCommand extends Command
{
    protected $signature = 'subscriptions:send-renewal-reminders';

    protected $description = 'Email clinic owners whose subscription is about to end';

    public function handle(SubscriptionLifecycleService $lifecycle): int
    {
        $this->info('Sent '.$lifecycle->sendRenewalReminders().' renewal reminder(s).');

        return self::SUCCESS;
    }
}
