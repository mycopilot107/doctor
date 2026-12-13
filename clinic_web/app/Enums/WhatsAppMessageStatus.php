<?php

namespace App\Enums;

enum WhatsAppMessageStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Sent => 'Sent',
            self::Delivered => 'Delivered',
            self::Read => 'Read',
            self::Failed => 'Failed',
            self::Skipped => 'Skipped',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Queued => 'secondary',
            self::Sent => 'info',
            self::Delivered => 'primary',
            self::Read => 'success',
            self::Failed => 'danger',
            self::Skipped => 'warning',
        };
    }

    /**
     * Delivery progress order; webhooks can arrive out of order and must
     * never move a message backwards.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Queued => 0,
            self::Sent => 1,
            self::Delivered => 2,
            self::Read => 3,
            self::Failed, self::Skipped => -1,
        };
    }
}
