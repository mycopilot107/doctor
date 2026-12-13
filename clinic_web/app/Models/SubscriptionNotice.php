<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Records that a renewal / expiry email was sent, so each goes out once per
 * billing period.
 */
class SubscriptionNotice extends Model
{
    protected $fillable = [
        'clinic_id',
        'subscription_id',
        'type',
        'period_end',
        'sent_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_end' => 'date',
            'sent_at' => 'datetime',
        ];
    }
}
