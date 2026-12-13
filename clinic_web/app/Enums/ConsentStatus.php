<?php

namespace App\Enums;

enum ConsentStatus: string
{
    case Unknown = 'unknown';
    case OptedIn = 'opted_in';
    case OptedOut = 'opted_out';

    public function label(): string
    {
        return match ($this) {
            self::Unknown => 'Not asked',
            self::OptedIn => 'Opted in',
            self::OptedOut => 'Opted out',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Unknown => 'secondary',
            self::OptedIn => 'success',
            self::OptedOut => 'danger',
        };
    }
}
