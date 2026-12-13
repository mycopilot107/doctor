<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Ops alert from monitor:check. Contains check names and short technical
 * messages only - never patient or clinic data.
 */
class SystemAlertNotification extends Notification
{
    /**
     * @param  array<string, array{status: string, message: string}>  $failing
     * @param  array<int, string>  $recovered
     */
    public function __construct(
        public readonly array $failing,
        public readonly array $recovered = [],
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
        $app = (string) config('app.name');

        $mail = (new MailMessage)
            ->subject($this->failing === []
                ? "[{$app}] Recovered: ".implode(', ', $this->recovered)
                : "[{$app}] ALERT: ".implode(', ', array_keys($this->failing)))
            ->greeting($this->failing === [] ? 'Health checks recovered' : 'Health checks failing');

        foreach ($this->failing as $name => $result) {
            $mail->line("**{$name}**: {$result['message']}");
        }

        if ($this->recovered !== []) {
            $mail->line('Recovered: '.implode(', ', $this->recovered).'.');
        }

        return $mail->line('Server: '.config('app.url'));
    }
}
