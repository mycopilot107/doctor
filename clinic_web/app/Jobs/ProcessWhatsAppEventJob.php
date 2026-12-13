<?php

namespace App\Jobs;

use App\Enums\NotificationEvent;
use App\Services\Notification\WhatsAppNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends one patient-facing WhatsApp notification. Transient API failures
 * (rate limits, 5xx, network) are retried; permanent ones are recorded on the
 * message log and not retried.
 */
class ProcessWhatsAppEventJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public string $event,
        public int $subjectId,
        public array $context = [],
    ) {}

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(WhatsAppNotificationService $whatsApp): void
    {
        $whatsApp->handle(
            NotificationEvent::from($this->event),
            $this->subjectId,
            $this->context,
            $this->attempts() >= $this->tries,
        );
    }
}
