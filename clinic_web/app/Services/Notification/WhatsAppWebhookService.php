<?php

namespace App\Services\Notification;

use App\Enums\ConsentStatus;
use App\Enums\WhatsAppMessageStatus;
use App\Exceptions\WhatsAppApiException;
use App\Models\WhatsAppMessage;
use Carbon\Carbon;
use Throwable;

/**
 * Applies WhatsApp Cloud API webhook events: delivery status updates for
 * messages we sent, and STOP / START replies from patients.
 */
class WhatsAppWebhookService
{
    private const OPT_OUT_KEYWORDS = ['STOP', 'STOPALL', 'UNSUBSCRIBE', 'OPTOUT', 'END', 'QUIT'];

    private const OPT_IN_KEYWORDS = ['START', 'UNSTOP', 'SUBSCRIBE', 'OPTIN'];

    public function __construct(
        private readonly PatientConsentService $consents,
        private readonly WhatsAppCloudService $client,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{statuses: int, consents: int}
     */
    public function handle(array $payload): array
    {
        $result = ['statuses' => 0, 'consents' => 0];

        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];

                foreach ($value['statuses'] ?? [] as $status) {
                    if ($this->applyStatus($status)) {
                        $result['statuses']++;
                    }
                }

                foreach ($value['messages'] ?? [] as $message) {
                    $result['consents'] += $this->applyInbound($message);
                }
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function applyStatus(array $status): bool
    {
        $wamid = $status['id'] ?? null;
        $newStatus = WhatsAppMessageStatus::tryFrom((string) ($status['status'] ?? ''));

        if (! is_string($wamid) || $newStatus === null || $newStatus === WhatsAppMessageStatus::Queued || $newStatus === WhatsAppMessageStatus::Skipped) {
            return false;
        }

        $message = WhatsAppMessage::withoutGlobalScopes()->where('wamid', $wamid)->first();

        if ($message === null) {
            return false;
        }

        $at = isset($status['timestamp']) && is_numeric($status['timestamp'])
            ? Carbon::createFromTimestamp((int) $status['timestamp'])
            : now();

        if ($newStatus === WhatsAppMessageStatus::Failed) {
            // A failure never overrides a message the patient's phone already received.
            if ($message->status->rank() >= WhatsAppMessageStatus::Delivered->rank()) {
                return false;
            }

            $error = $status['errors'][0] ?? [];

            $message->update([
                'status' => WhatsAppMessageStatus::Failed,
                'failed_at' => $at,
                'error_code' => isset($error['code']) ? (string) $error['code'] : null,
                'status_reason' => mb_substr((string) ($error['title'] ?? $error['message'] ?? 'Delivery failed'), 0, 240),
            ]);

            return true;
        }

        // Webhooks can arrive out of order; never move a message backwards.
        if ($newStatus->rank() <= $message->status->rank()) {
            return false;
        }

        $attributes = ['status' => $newStatus];

        if ($newStatus === WhatsAppMessageStatus::Sent) {
            $attributes['sent_at'] = $message->sent_at ?? $at;
        }

        if ($newStatus->rank() >= WhatsAppMessageStatus::Delivered->rank()) {
            $attributes['sent_at'] = $message->sent_at ?? $at;
            $attributes['delivered_at'] = $message->delivered_at ?? $at;
        }

        if ($newStatus === WhatsAppMessageStatus::Read) {
            $attributes['read_at'] = $at;
        }

        $message->update($attributes + ['status_reason' => null, 'failed_at' => null]);

        return true;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function applyInbound(array $message): int
    {
        $from = $message['from'] ?? null;

        if (! is_string($from) || $from === '') {
            return 0;
        }

        $text = match ($message['type'] ?? null) {
            'text' => $message['text']['body'] ?? '',
            'button' => $message['button']['payload'] ?? $message['button']['text'] ?? '',
            default => '',
        };

        $keyword = strtoupper((string) preg_replace('/[^A-Za-z]/', '', (string) $text));

        $status = match (true) {
            in_array($keyword, self::OPT_OUT_KEYWORDS, true) => ConsentStatus::OptedOut,
            in_array($keyword, self::OPT_IN_KEYWORDS, true) => ConsentStatus::OptedIn,
            default => null,
        };

        if ($status === null) {
            return 0;
        }

        $changed = $this->consents->recordFromInbound($from, $status);

        $this->confirm($from, $status);

        return $changed;
    }

    /**
     * Acknowledge the choice. Free text is allowed here because the patient
     * messaged us first (customer service window); failures are not fatal.
     */
    private function confirm(string $to, ConsentStatus $status): void
    {
        if (! $this->client->isConfigured()) {
            return;
        }

        $text = $status === ConsentStatus::OptedOut
            ? 'You have been unsubscribed and will no longer receive WhatsApp messages from your clinic. Reply START to subscribe again.'
            : 'You are subscribed to WhatsApp updates from your clinic. Reply STOP at any time to unsubscribe.';

        try {
            $this->client->sendText($to, $text);
        } catch (WhatsAppApiException|Throwable $e) {
            report($e);
        }
    }
}
