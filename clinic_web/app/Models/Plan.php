<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\PlanFeature;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Plan extends Model
{
    use SoftDeletes;

    /**
     * Resource name => plan column holding its limit (NULL = unlimited).
     *
     * @var array<string, string>
     */
    public const LIMITS = [
        'users' => 'max_users',
        'doctors' => 'max_doctors',
        'staff' => 'max_staff',
        'patients' => 'max_patients',
        'storage' => 'max_storage_mb',
    ];

    protected $table = 'subscription_plans';

    protected $fillable = [
        'name',
        'slug',
        'description',
        'price_monthly',
        'currency',
        'price_yearly',
        'features',
        'capabilities',
        'max_users',
        'max_doctors',
        'max_staff',
        'max_patients',
        'max_storage_mb',
        'trial_days',
        'is_free',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_monthly' => 'decimal:2',
            'price_yearly' => 'decimal:2',
            'features' => 'array',
            'capabilities' => 'array',
            'max_users' => 'integer',
            'max_doctors' => 'integer',
            'max_staff' => 'integer',
            'max_patients' => 'integer',
            'max_storage_mb' => 'integer',
            'trial_days' => 'integer',
            'is_free' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Whether the plan includes a feature. A plan with no capability list at
     * all is a legacy plan and is treated as unrestricted.
     */
    public function hasFeature(PlanFeature $feature): bool
    {
        return $this->capabilities === null || in_array($feature->value, $this->capabilities, true);
    }

    /**
     * Limit for a resource ("doctors", "staff", ...); null means unlimited.
     */
    public function limitFor(string $resource): ?int
    {
        return $this->{self::LIMITS[$resource]};
    }

    public function priceFor(BillingCycle $cycle): ?float
    {
        if ($this->is_free) {
            return 0.0;
        }

        $price = $cycle === BillingCycle::Yearly ? $this->price_yearly : $this->price_monthly;

        return $price === null ? null : (float) $price;
    }

    public function offersCycle(BillingCycle $cycle): bool
    {
        return $this->priceFor($cycle) !== null;
    }
}
