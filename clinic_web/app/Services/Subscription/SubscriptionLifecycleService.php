<?php

namespace App\Services\Subscription;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Notifications\SubscriptionBillingNotification;

/**
 * Time-driven subscription changes, run by the scheduler: renewal reminders,
 * the grace period after a paid period ends, and expiry.
 */
class SubscriptionLifecycleService
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly SubscriptionNotifier $notifier,
        private readonly BillingSettings $settings,
    ) {}

    /**
     * Move subscriptions whose period ended into grace (past due), and
     * expire the ones that are out of grace. Trials have no grace period.
     *
     * @return array{grace: int, expired: int}
     */
    public function processExpiries(): array
    {
        $grace = 0;
        $expired = 0;

        Subscription::withoutGlobalScopes()
            ->with('plan')
            ->whereIn('status', [
                SubscriptionStatus::Active->value,
                SubscriptionStatus::PastDue->value,
                SubscriptionStatus::Trial->value,
            ])
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now())
            ->each(function (Subscription $subscription) use (&$grace, &$expired): void {
                // Only the clinic's current subscription matters; older rows
                // were already replaced.
                if ($this->subscriptions->currentFor($subscription->clinic_id)?->id !== $subscription->id) {
                    $subscription->forceFill(['status' => SubscriptionStatus::Cancelled])->save();

                    return;
                }

                if ($subscription->status !== SubscriptionStatus::Trial && $subscription->isInGracePeriod()) {
                    if ($subscription->status === SubscriptionStatus::Active) {
                        $subscription->forceFill(['status' => SubscriptionStatus::PastDue])->save();
                        $grace++;
                    }

                    $this->notifier->notifyOnce(
                        $subscription,
                        SubscriptionBillingNotification::GRACE_STARTED,
                        'grace_started',
                        ['grace_ends_at' => $subscription->graceEndsAt()?->format('d M Y')],
                    );

                    return;
                }

                $subscription->forceFill(['status' => SubscriptionStatus::Expired])->save();
                $expired++;

                $this->notifier->notifyOnce($subscription, SubscriptionBillingNotification::EXPIRED, 'expired');
            });

        return ['grace' => $grace, 'expired' => $expired];
    }

    /**
     * Email owners whose subscription ends soon (once per reminder window and
     * period). Cancelled subscriptions are skipped: the owner chose to leave.
     *
     * @return int Number of reminders sent
     */
    public function sendRenewalReminders(): int
    {
        $windows = $this->settings->reminderDays();

        if ($windows === []) {
            return 0;
        }

        $sent = 0;

        Subscription::withoutGlobalScopes()
            ->with('plan')
            ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Trial->value])
            ->where('ends_at', '>', now())
            ->where('ends_at', '<=', now()->addDays(max($windows)))
            ->each(function (Subscription $subscription) use ($windows, &$sent): void {
                if ($this->subscriptions->currentFor($subscription->clinic_id)?->id !== $subscription->id) {
                    return;
                }

                $days = $subscription->daysRemaining() ?? 0;

                // The tightest window that still covers the days left.
                $window = collect($windows)->filter(fn (int $day): bool => $day >= $days)->min();

                if ($window === null) {
                    return;
                }

                $delivered = $this->notifier->notifyOnce(
                    $subscription,
                    SubscriptionBillingNotification::RENEWAL_REMINDER,
                    'renewal_'.$window,
                    ['days' => $days, 'trial' => $subscription->status === SubscriptionStatus::Trial],
                );

                $sent += $delivered ? 1 : 0;
            });

        return $sent;
    }
}
