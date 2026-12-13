<?php

namespace App\Services\Subscription;

use App\Enums\UserRole;
use App\Models\Subscription;
use App\Models\SubscriptionNotice;
use App\Models\User;
use App\Notifications\SubscriptionBillingNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;

/**
 * Sends billing emails to a clinic's owners. Scheduled notices are recorded
 * so each one goes out once per billing period.
 */
class SubscriptionNotifier
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function notifyOwners(Subscription $subscription, string $type, array $data = []): void
    {
        $owners = User::query()
            ->where('clinic_id', $subscription->clinic_id)
            ->where('role', UserRole::ClinicOwner->value)
            ->where('is_active', true)
            ->whereNotNull('email')
            ->get();

        if ($owners->isEmpty()) {
            return;
        }

        Notification::send($owners, new SubscriptionBillingNotification($type, $subscription->id, $data));
    }

    /**
     * Notify once for the subscription's current period.
     *
     * @param  array<string, mixed>  $data
     */
    public function notifyOnce(Subscription $subscription, string $type, string $noticeKey, array $data = []): bool
    {
        try {
            SubscriptionNotice::create([
                'clinic_id' => $subscription->clinic_id,
                'subscription_id' => $subscription->id,
                'type' => $noticeKey,
                'period_end' => $subscription->ends_at?->toDateString(),
                'sent_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        $this->notifyOwners($subscription, $type, $data);

        return true;
    }
}
