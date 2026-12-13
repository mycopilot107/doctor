<?php

namespace App\Enums;

enum ClinicStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Trial = 'trial';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Suspended => 'Suspended',
            self::Trial => 'Trial',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Suspended => 'danger',
            self::Trial => 'warning',
        };
    }

    public function canAccess(): bool
    {
        return $this !== self::Suspended;
    }
}
