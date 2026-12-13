<?php

namespace App\Services\Notification;

use App\Models\DeviceToken;
use App\Models\User;
use App\Support\TenantContext;

class DeviceTokenService
{
    public function register(User $user, string $token, string $platform = 'android', ?string $deviceName = null): DeviceToken
    {
        $clinicId = $user->clinic_id ?? app(TenantContext::class)->id();

        return DeviceToken::withoutGlobalScopes()->updateOrCreate(
            ['token' => $token],
            [
                'clinic_id' => $clinicId,
                'user_id' => $user->id,
                'platform' => $platform,
                'device_name' => $deviceName,
                'last_used_at' => now(),
            ],
        );
    }

    public function unregister(User $user, string $token): void
    {
        DeviceToken::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where('token', $token)
            ->delete();
    }
}
