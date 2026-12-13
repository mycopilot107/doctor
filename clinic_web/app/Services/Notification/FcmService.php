<?php

namespace App\Services\Notification;

use App\Models\DeviceToken;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Firebase Cloud Messaging via the HTTP v1 API (the legacy server-key API has
 * been shut down). Authenticates with a service-account JSON file referenced
 * by FCM_CREDENTIALS; no extra packages are needed.
 *
 * When credentials are missing (local/demo) nothing is sent and the call
 * succeeds, so the app works without Firebase.
 */
class FcmService
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const TOKEN_CACHE_KEY = 'fcm.access_token';

    /**
     * @param  Collection<int, DeviceToken>|array<int, string>  $tokens
     * @param  array<string, scalar>  $data
     */
    public function send(Collection|array $tokens, string $title, string $body, array $data = []): bool
    {
        $tokenList = collect($tokens)
            ->map(fn ($item) => $item instanceof DeviceToken ? $item->token : (string) $item)
            ->filter()
            ->unique()
            ->values();

        if ($tokenList->isEmpty()) {
            return true;
        }

        $credentials = $this->credentials();

        if ($credentials === null) {
            // Titles and bodies can contain patient names, so only counts are logged.
            Log::info('FCM skipped (not configured)', ['tokens' => $tokenList->count()]);

            return true;
        }

        $accessToken = $this->accessToken($credentials);

        if ($accessToken === null) {
            return false;
        }

        $projectId = config('services.fcm.project_id') ?: ($credentials['project_id'] ?? null);

        if (blank($projectId)) {
            Log::warning('FCM project id is not configured.');

            return false;
        }

        $url = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
        $allSent = true;

        foreach ($tokenList as $token) {
            try {
                $response = Http::withToken($accessToken)->acceptJson()->timeout(10)->post($url, [
                    'message' => [
                        'token' => $token,
                        'notification' => ['title' => $title, 'body' => $body],
                        'data' => array_map('strval', $data),
                        'android' => ['priority' => 'HIGH'],
                    ],
                ]);
            } catch (ConnectionException) {
                $allSent = false;

                continue;
            }

            if ($response->successful()) {
                continue;
            }

            $allSent = false;
            $status = (string) $response->json('error.status');

            // The device uninstalled the app or the token expired: forget it.
            if (in_array($status, ['UNREGISTERED', 'INVALID_ARGUMENT', 'NOT_FOUND'], true)) {
                DeviceToken::withoutGlobalScopes()->where('token', $token)->delete();
            }

            Log::warning('FCM send failed', ['status' => $response->status(), 'fcm_status' => $status]);
        }

        return $allSent;
    }

    /**
     * @return array{client_email: string, private_key: string, project_id?: string}|null
     */
    private function credentials(): ?array
    {
        $path = config('services.fcm.credentials');

        if (blank($path) || ! is_readable($path)) {
            return null;
        }

        $json = json_decode((string) file_get_contents($path), true);

        if (! is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
            return null;
        }

        return $json;
    }

    /**
     * @param  array{client_email: string, private_key: string}  $credentials
     */
    private function accessToken(array $credentials): ?string
    {
        $cached = Cache::get(self::TOKEN_CACHE_KEY);

        if (is_string($cached)) {
            return $cached;
        }

        $now = time();
        $claims = [
            'iss' => $credentials['client_email'],
            'scope' => self::SCOPE,
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ];

        $unsigned = $this->base64Url('{"alg":"RS256","typ":"JWT"}').'.'.$this->base64Url((string) json_encode($claims));

        if (! openssl_sign($unsigned, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            Log::warning('FCM could not sign the service-account assertion.');

            return null;
        }

        try {
            $response = Http::asForm()->timeout(10)->post($claims['aud'], [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned.'.'.$this->base64Url($signature),
            ]);
        } catch (ConnectionException) {
            return null;
        }

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token)) {
            Log::warning('FCM authentication failed', ['status' => $response->status()]);

            return null;
        }

        Cache::put(self::TOKEN_CACHE_KEY, $token, max(60, (int) $response->json('expires_in', 3600) - 120));

        return $token;
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
