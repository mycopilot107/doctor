<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Payment secrets and Razorpay identifiers are intentionally not exposed.
 *
 * @mixin Subscription
 */
class SubscriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'billing_cycle' => $this->billing_cycle,
            'has_access' => $this->grantsAccess(),
            'in_grace_period' => $this->isInGracePeriod(),
            'grace_ends_at' => $this->isInGracePeriod() ? $this->graceEndsAt()?->toIso8601String() : null,
            'days_remaining' => $this->daysRemaining(),
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'plan' => new PlanResource($this->whenLoaded('plan')),
        ];
    }
}
