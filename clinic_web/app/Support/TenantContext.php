<?php

namespace App\Support;

use App\Models\User;

/**
 * Holds the clinic (tenant) for the current request.
 *
 * Registered as a singleton in AppServiceProvider.
 */
class TenantContext
{
    private ?int $clinicId = null;

    private ?User $actor = null;

    public function set(?int $clinicId, ?User $actor = null): void
    {
        $this->clinicId = $clinicId;
        $this->actor = $actor;
    }

    public function id(): ?int
    {
        return $this->clinicId;
    }

    public function actor(): ?User
    {
        return $this->actor;
    }

    public function clear(): void
    {
        $this->clinicId = null;
        $this->actor = null;
    }

    public function has(): bool
    {
        return $this->clinicId !== null;
    }
}
