<?php

namespace App\Jobs;

use App\Enums\WhatsAppMessageStatus;
use App\Models\WhatsAppMessage;
use App\Services\Notification\WhatsAppNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Re-sends an existing message log entry (manual retry of a failed message).
 */
class SendQueuedWhatsAppMessageJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $messageId) {}

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(WhatsAppNotificationService $whatsApp): void
    {
        $message = WhatsAppMessage::withoutGlobalScopes()->find($this->messageId);

        if ($message === null || $message->status !== WhatsAppMessageStatus::Queued) {
            return;
        }

        $whatsApp->deliver($message, $this->attempts() >= $this->tries);
    }
}
