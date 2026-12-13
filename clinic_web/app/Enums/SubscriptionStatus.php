<?php

namespace App\Enums;

enum SubscriptionStatus: string
{
    case Trial = 'trial';
    case Active = 'active';
    case PastDue = 'past_due';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    // Created when a checkout starts; becomes Active once payment is verified.
    case Pending = 'pending';

    public function label(): string
    {
        return match ($this) {
            self::Trial => 'Trial',
            self::Active => 'Active',
            self::PastDue => 'Past due',
            self::Cancelled => 'Cancelled',
            self::Expired => 'Expired',
            self::Pending => 'Pending payment',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Trial => 'warning',
            self::Active => 'success',
            self::PastDue => 'danger',
            self::Cancelled => 'secondary',
            self::Expired => 'dark',
            self::Pending => 'info',
        };
    }

    /**
     * Statuses that normally grant access to the clinic area.
     */
    public function isLive(): bool
    {
        return $this === self::Active || $this === self::Trial;
    }
}
