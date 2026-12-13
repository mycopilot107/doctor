<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Billing emails to clinic owners: payment received / failed, renewal
 * reminders, grace period and expiry notices.
 */
class SubscriptionBillingNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public const PAYMENT_RECEIVED = 'payment_received';

    public const PAYMENT_FAILED = 'payment_failed';

    public const RENEWAL_REMINDER = 'renewal_reminder';

    public const GRACE_STARTED = 'grace_started';

    public const EXPIRED = 'expired';

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly string $type,
        public readonly int $subscriptionId,
        public readonly array $data = [],
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subscription = Subscription::withoutGlobalScopes()->with(['plan', 'clinic'])->find($this->subscriptionId);
        $plan = $subscription?->plan?->name ?? 'your';
        $clinic = $subscription?->clinic?->name ?? 'your clinic';
        $endsAt = $subscription?->ends_at?->format('d M Y');
        $url = route('clinic.subscription.show');

        $mail = (new MailMessage)->greeting("Hello {$notifiable->name},");

        switch ($this->type) {
            case self::PAYMENT_RECEIVED:
                $mail->subject('Payment received - '.$this->data['invoice_no'])
                    ->line("We received your payment of {$this->data['total']} for the {$plan} plan of {$clinic}.")
                    ->line("Your subscription is active until {$endsAt}.")
                    ->line("Tax invoice {$this->data['invoice_no']} is available on your subscription page.");
                break;

            case self::PAYMENT_FAILED:
                $mail->subject('Subscription payment failed')
                    ->line("A payment for the {$plan} plan of {$clinic} could not be completed.")
                    ->line('Reason: '.($this->data['reason'] ?? 'The payment was declined.'))
                    ->line('No money is taken for a failed payment. You can try again from your subscription page.');
                break;

            case self::RENEWAL_REMINDER:
                $days = (int) ($this->data['days'] ?? 0);
                $unit = $days === 1 ? 'day' : 'days';

                if ($this->data['trial'] ?? false) {
                    $mail->subject("Your free trial ends in {$days} {$unit}")
                        ->line("The trial of {$clinic} ends on {$endsAt}.")
                        ->line('Choose a plan before then to keep using the product without interruption.');
                    break;
                }

                $mail->subject("Your {$plan} plan ends in {$days} {$unit}")
                    ->line("The {$plan} subscription of {$clinic} ends on {$endsAt}.")
                    ->line('Renew before then to keep using all features without interruption.');
                break;

            case self::GRACE_STARTED:
                $graceEnds = $this->data['grace_ends_at'] ?? '';
                $mail->subject('Your subscription has ended - renew now')
                    ->line("The {$plan} subscription of {$clinic} ended on {$endsAt}.")
                    ->line("You can keep using the product until {$graceEnds}. After that, access is blocked until you renew.");
                break;

            default:
                $mail->subject('Your subscription has expired')
                    ->line("The {$plan} subscription of {$clinic} has expired and access is now blocked.")
                    ->line('Your data is safe. Renew your plan to continue where you left off.');
        }

        return $mail->action('Open subscription page', $url);
    }
}
