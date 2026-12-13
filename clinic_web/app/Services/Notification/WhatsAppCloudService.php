<?php

namespace App\Services\Notification;

use App\Exceptions\WhatsAppApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Thin client for the official WhatsApp Business Cloud API (Meta Graph API).
 *
 * Business-initiated messages are always sent as pre-approved templates.
 * Free-form text is only available for replying to a patient who messaged
 * us first (the 24-hour customer service window).
 */
class WhatsAppCloudService
{
    private const ENDPOINT = 'https://graph.facebook.com';

    private const MAX_PARAMETER_LENGTH = 1024;

    public function isConfigured(): bool
    {
        return (bool) config('services.whatsapp.enabled')
            && filled(config('services.whatsapp.access_token'))
            && filled(config('services.whatsapp.phone_number_id'));
    }

    /**
     * Send an approved template with ordered body parameters.
     *
     * @param  array<int, string>  $bodyParameters
     * @return string The WhatsApp message id (wamid)
     *
     * @throws WhatsAppApiException
     */
    public function sendTemplate(string $to, string $templateName, string $language, array $bodyParameters): string
    {
        $template = [
            'name' => $templateName,
            'language' => ['code' => $language],
        ];

        if ($bodyParameters !== []) {
            $template['components'] = [[
                'type' => 'body',
                'parameters' => array_map(
                    fn (string $value): array => ['type' => 'text', 'text' => $this->sanitizeParameter($value)],
                    array_values($bodyParameters),
                ),
            ]];
        }

        return $this->post([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'template',
            'template' => $template,
        ]);
    }

    /**
     * Free-form text; only valid inside the patient-initiated service window.
     *
     * @throws WhatsAppApiException
     */
    public function sendText(string $to, string $text): string
    {
        return $this->post([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => $text],
        ]);
    }

    /**
     * Validate the X-Hub-Signature-256 header Meta adds to webhook posts.
     * Fails closed when no app secret is configured.
     */
    public function isValidSignature(string $payload, ?string $header): bool
    {
        $secret = (string) config('services.whatsapp.app_secret');

        if ($secret === '' || $header === null || ! str_starts_with($header, 'sha256=')) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $payload, $secret), substr($header, 7));
    }

    /**
     * Template parameters cannot contain newlines, tabs or runs of 4+ spaces,
     * and cannot be empty.
     */
    public function sanitizeParameter(string $value): string
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', $value));
        $clean = mb_substr($clean, 0, self::MAX_PARAMETER_LENGTH);

        return $clean === '' ? '-' : $clean;
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws WhatsAppApiException
     */
    private function post(array $payload): string
    {
        if (! $this->isConfigured()) {
            throw new WhatsAppApiException('WhatsApp Cloud API is not configured.', 'not_configured');
        }

        $url = sprintf(
            '%s/%s/%s/messages',
            self::ENDPOINT,
            config('services.whatsapp.api_version'),
            config('services.whatsapp.phone_number_id'),
        );

        try {
            $response = Http::withToken((string) config('services.whatsapp.access_token'))
                ->acceptJson()
                ->asJson()
                ->timeout(15)
                ->post($url, $payload);
        } catch (ConnectionException) {
            throw new WhatsAppApiException('Could not reach the WhatsApp Cloud API.', 'connection', true);
        }

        if ($response->failed()) {
            throw $this->exceptionFor($response);
        }

        $messageId = $response->json('messages.0.id');

        if (! is_string($messageId) || $messageId === '') {
            throw new WhatsAppApiException('WhatsApp Cloud API returned no message id.', 'no_message_id');
        }

        return $messageId;
    }

    private function exceptionFor(Response $response): WhatsAppApiException
    {
        $code = $response->json('error.code');
        $message = (string) ($response->json('error.message') ?? 'WhatsApp Cloud API request failed.');

        // 429 and 5xx are transient; 130429 / 80007 are Meta rate-limit codes.
        $retryable = $response->status() === 429
            || $response->serverError()
            || in_array((int) $code, [130429, 80007, 131056], true);

        return new WhatsAppApiException(
            mb_substr($message, 0, 240),
            $code === null ? (string) $response->status() : (string) $code,
            $retryable,
        );
    }
}
