<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\PlanFeature;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Plan
 */
class PlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'price_monthly' => $this->price_monthly,
            'price_yearly' => $this->price_yearly,
            'features' => $this->features ?? [],
            'limits' => [
                'doctors' => $this->max_doctors,
                'staff' => $this->max_staff,
                'users' => $this->max_users,
                'patients' => $this->max_patients,
                'storage_mb' => $this->max_storage_mb,
            ],
            'capabilities' => collect(PlanFeature::cases())
                ->mapWithKeys(fn (PlanFeature $feature): array => [$feature->value => $this->hasFeature($feature)])
                ->all(),
        ];
    }
}
