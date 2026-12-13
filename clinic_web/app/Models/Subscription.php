<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Services\Subscription\BillingSettings;
use App\Traits\BelongsToClinic;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subscription extends Model
{
    use BelongsToClinic, SoftDeletes;

    protected $fillable = [
        'clinic_id',
        'plan_id',
        'status',
        'billing_cycle',
        'razorpay_subscription_id',
        'razorpay_customer_id',
        'starts_at',
        'ends_at',
        'trial_ends_at',
        'cancelled_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    /**
     * Whether this subscription currently lets the clinic use the product.
     *
     * - Expired and Pending subscriptions never grant access.
     * - With an end date in the future: access (so a cancelled subscription
     *   keeps working until the paid period runs out).
     * - Active / past-due subscriptions whose period just ended keep access
     *   for the grace period so the owner has time to renew.
     * - Without an end date: only Active / Trial subscriptions count.
     */
    public function grantsAccess(): bool
    {
        if (in_array($this->status, [SubscriptionStatus::Expired, SubscriptionStatus::Pending], true)) {
            return false;
        }

        if ($this->ends_at === null) {
            return $this->status->isLive();
        }

        return $this->ends_at->isFuture() || $this->isInGracePeriod();
    }

    /**
     * The paid period has ended but access continues for a few more days.
     */
    public function isInGracePeriod(): bool
    {
        if ($this->ends_at === null || $this->ends_at->isFuture()) {
            return false;
        }

        if (! in_array($this->status, [SubscriptionStatus::Active, SubscriptionStatus::PastDue], true)) {
            return false;
        }

        return $this->graceEndsAt()->isFuture();
    }

    public function graceEndsAt(): ?CarbonInterface
    {
        return $this->ends_at?->copy()->addDays(app(BillingSettings::class)->graceDays());
    }

    /**
     * Whole days until the paid period ends (0 or negative once it has).
     */
    public function daysRemaining(): ?int
    {
        return $this->ends_at === null ? null : (int) ceil(now()->diffInSeconds($this->ends_at, false) / 86400);
    }
}
