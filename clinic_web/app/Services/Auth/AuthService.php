<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    /**
     * Failed attempts allowed per login identifier + IP address per minute.
     */
    public const MAX_ATTEMPTS_PER_IP = 5;

    /**
     * Failed attempts allowed per login identifier (any IP) per 15 minutes,
     * so distributed guessing against one account is also slowed down.
     */
    public const MAX_ATTEMPTS_PER_ACCOUNT = 20;

    /**
     * Verify credentials using email OR mobile as the login identifier.
     *
     * @throws ValidationException
     */
    public function attemptLogin(string $login, string $password, ?string $ip = null): User
    {
        $login = trim($login);
        $field = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'mobile';

        if ($field === 'mobile') {
            $login = $this->normalizeMobile($login);
        }

        $ipKey = $this->ipThrottleKey($login, $ip);
        $accountKey = $this->accountThrottleKey($login);

        $this->ensureNotLockedOut($ipKey, $accountKey);

        $user = User::query()
            ->with('clinic')
            ->where($field, $login)
            ->first();

        // Hash even for unknown users so response timing does not reveal
        // which identifiers are registered.
        $passwordMatches = Hash::check($password, $user?->password ?? $this->dummyHash());

        if ($user === null || ! $passwordMatches) {
            RateLimiter::hit($ipKey, 60);
            RateLimiter::hit($accountKey, 15 * 60);

            throw ValidationException::withMessages([
                'login' => [__('auth.failed')],
            ]);
        }

        RateLimiter::clear($ipKey);
        RateLimiter::clear($accountKey);

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'login' => ['This account has been deactivated. Please contact your administrator.'],
            ]);
        }

        if ($user->clinic !== null && ! $user->clinic->status->canAccess()) {
            throw ValidationException::withMessages([
                'login' => ['Your clinic account is suspended. Please contact support.'],
            ]);
        }

        return $user;
    }

    /**
     * Create a Sanctum personal access token and return the plain-text value.
     */
    public function createToken(User $user, string $deviceName = 'api'): string
    {
        return $user->createToken($deviceName)->plainTextToken;
    }

    /**
     * Where the user should land after logging in.
     */
    public function homeRouteFor(User $user): string
    {
        return $user->isSuperAdmin() ? 'superadmin.dashboard' : 'clinic.dashboard';
    }

    public function normalizeMobile(string $mobile): string
    {
        return preg_replace('/[\s\-()]/', '', $mobile) ?? $mobile;
    }

    /**
     * @throws ValidationException
     */
    private function ensureNotLockedOut(string $ipKey, string $accountKey): void
    {
        $lockedKey = match (true) {
            RateLimiter::tooManyAttempts($ipKey, self::MAX_ATTEMPTS_PER_IP) => $ipKey,
            RateLimiter::tooManyAttempts($accountKey, self::MAX_ATTEMPTS_PER_ACCOUNT) => $accountKey,
            default => null,
        };

        if ($lockedKey === null) {
            return;
        }

        $seconds = RateLimiter::availableIn($lockedKey);

        throw ValidationException::withMessages([
            'login' => [__('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => (int) ceil($seconds / 60),
            ])],
        ])->status(429);
    }

    private function ipThrottleKey(string $login, ?string $ip): string
    {
        return 'login:'.sha1(Str::lower($login)).'|'.($ip ?? 'unknown');
    }

    private function accountThrottleKey(string $login): string
    {
        return 'login-account:'.sha1(Str::lower($login));
    }

    private function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(Str::random(32));
    }
}
