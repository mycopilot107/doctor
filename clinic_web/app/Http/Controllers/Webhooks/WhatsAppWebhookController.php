<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Notification\WhatsAppCloudService;
use App\Services\Notification\WhatsAppWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WhatsAppWebhookController extends Controller
{
    /**
     * Meta's subscription handshake (hub.challenge).
     */
    public function verify(Request $request): Response
    {
        $expected = (string) config('services.whatsapp.verify_token');
        $given = (string) $request->query('hub_verify_token', '');

        if ($expected === ''
            || $request->query('hub_mode') !== 'subscribe'
            || ! hash_equals($expected, $given)) {
            abort(403);
        }

        return response((string) $request->query('hub_challenge', ''), 200, ['Content-Type' => 'text/plain']);
    }

    /**
     * Delivery statuses and inbound replies. Authenticated by the
     * X-Hub-Signature-256 HMAC, not by a CSRF token or session.
     */
    public function handle(Request $request, WhatsAppCloudService $client, WhatsAppWebhookService $webhook): JsonResponse
    {
        if (! $client->isValidSignature($request->getContent(), $request->header('X-Hub-Signature-256'))) {
            return response()->json(['message' => 'Invalid signature.'], 403);
        }

        $payload = json_decode($request->getContent(), true);

        if (! is_array($payload)) {
            return response()->json(['message' => 'Invalid payload.'], 400);
        }

        return response()->json(['status' => 'ok', ...$webhook->handle($payload)]);
    }
}
