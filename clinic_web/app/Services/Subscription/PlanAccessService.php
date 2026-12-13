<?php

namespace App\Services\Subscription;

use App\Enums\PlanFeature;
use App\Enums\UserRole;
use App\Exceptions\PlanRestrictedException;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Single place that answers "does the clinic's plan allow this?".
 *
 * Limits and features are read from the clinic's current subscription plan.
 * Both the web and API layers go through here, so enforcement never relies on
 * the UI hiding a button.
 *
 * Semantics:
 * - A NULL limit means unlimited; 0 means the resource is not available.
 * - A clinic without an accessible subscription has no plan: features are
 *   denied, and limits are not applied (the "subscribed" middleware is what
 *   blocks the clinic in that case).
 * - Existing data above a limit (after a downgrade) is kept; only creating
 *   or re-activating beyond the limit is refused.
 */
class PlanAccessService
{
    /** @var array<string, string> */
    private const LABELS = [
        'users' => 'users',
        'doctors' => 'doctors',
        'staff' => 'staff members',
        'patients' => 'patients',
        'storage' => 'MB of document storage',
    ];

    public function __construct(private readonly SubscriptionService $subscriptions) {}

    /**
     * The plan the clinic can currently use, or null when it has no access.
     */
    public function planFor(Clinic|int $clinic): ?Plan
    {
        $subscription = $this->subscriptions->currentFor($clinic);

        return $subscription?->grantsAccess() ? $subscription->plan : null;
    }

    public function hasFeature(Clinic|int $clinic, PlanFeature $feature): bool
    {
        return $this->planFor($clinic)?->hasFeature($feature) ?? false;
    }

    /**
     * @throws PlanRestrictedException
     */
    public function assertFeature(Clinic|int $clinic, PlanFeature $feature): void
    {
        if (! $this->hasFeature($clinic, $feature)) {
            throw PlanRestrictedException::featureUnavailable($feature->value, $feature->label());
        }
    }

    public function limit(Clinic|int $clinic, string $resource): ?int
    {
        return $this->planFor($clinic)?->limitFor($resource);
    }

    /**
     * Current usage of a resource, counted across the whole clinic.
     */
    public function usage(Clinic|int $clinic, string $resource): int
    {
        $clinicId = $clinic instanceof Clinic ? $clinic->id : $clinic;

        return match ($resource) {
            'users' => $this->activeUsers($clinicId)->count(),
            'doctors' => $this->activeUsers($clinicId)->where('role', UserRole::Doctor->value)->count(),
            'staff' => $this->activeUsers($clinicId)
                ->whereIn('role', [UserRole::Receptionist->value, UserRole::ClinicAssistant->value])
                ->count(),
            'patients' => Patient::query()->withoutGlobalScope('clinic')->where('clinic_id', $clinicId)->count(),
            'storage' => (int) ceil(
                (int) PatientDocument::query()->withoutGlobalScope('clinic')->where('clinic_id', $clinicId)->sum('file_size') / 1048576,
            ),
            default => throw new \InvalidArgumentException("Unknown plan resource [{$resource}]."),
        };
    }

    /**
     * How many more of the resource can be added (null = unlimited).
     */
    public function remaining(Clinic|int $clinic, string $resource): ?int
    {
        $limit = $this->limit($clinic, $resource);

        return $limit === null ? null : max(0, $limit - $this->usage($clinic, $resource));
    }

    /**
     * @throws PlanRestrictedException when adding $additional would exceed the limit
     */
    public function assertWithinLimit(Clinic|int $clinic, string $resource, int $additional = 1): void
    {
        $limit = $this->limit($clinic, $resource);

        if ($limit === null) {
            return;
        }

        $usage = $this->usage($clinic, $resource);

        if ($usage + $additional > $limit) {
            throw PlanRestrictedException::limitReached($resource, self::LABELS[$resource], $limit, $usage);
        }
    }

    /**
     * Check a file of the given size fits in the plan's storage allowance.
     *
     * @throws PlanRestrictedException
     */
    public function assertCanStore(Clinic|int $clinic, int $bytes): void
    {
        $limit = $this->limit($clinic, 'storage');

        if ($limit === null) {
            return;
        }

        $clinicId = $clinic instanceof Clinic ? $clinic->id : $clinic;
        $usedBytes = (int) PatientDocument::query()->withoutGlobalScope('clinic')->where('clinic_id', $clinicId)->sum('file_size');

        if ($usedBytes + $bytes > $limit * 1048576) {
            throw PlanRestrictedException::limitReached('storage', self::LABELS['storage'], $limit, (int) ceil($usedBytes / 1048576));
        }
    }

    /**
     * Check a new (or re-activated) team member of the role is allowed.
     * Doctors count against the doctor limit; front-desk roles need the
     * staff-management feature and count against the staff limit. Every
     * member also counts against the overall user limit.
     *
     * Runs a row lock on the clinic when inside a transaction so two
     * simultaneous requests cannot both take the last seat. Pass
     * $isNewSeat = false when an already-active member only changes role.
     *
     * @throws PlanRestrictedException
     */
    public function assertCanAddMember(Clinic|int $clinic, UserRole $role, bool $isNewSeat = true): void
    {
        $clinicId = $clinic instanceof Clinic ? $clinic->id : $clinic;

        if (DB::transactionLevel() > 0) {
            Clinic::query()->whereKey($clinicId)->lockForUpdate()->first();
        }

        if ($role === UserRole::Doctor) {
            $this->assertWithinLimit($clinicId, 'doctors');
        } elseif (in_array($role, [UserRole::Receptionist, UserRole::ClinicAssistant], true)) {
            $this->assertFeature($clinicId, PlanFeature::StaffManagement);
            $this->assertWithinLimit($clinicId, 'staff');
        }

        if ($isNewSeat) {
            $this->assertWithinLimit($clinicId, 'users');
        }
    }

    /**
     * Limits, usage and features for display (clinic subscription page, API).
     *
     * @return array{limits: array<string, array{label: string, limit: int|null, usage: int, remaining: int|null, at_limit: bool}>, features: array<string, array{label: string, description: string, enabled: bool}>}
     */
    public function summary(Clinic|int $clinic): array
    {
        $plan = $this->planFor($clinic);
        $limits = [];

        foreach (['doctors' => 'Doctors', 'staff' => 'Staff', 'patients' => 'Patients', 'storage' => 'Document storage (MB)', 'users' => 'Total users'] as $resource => $label) {
            $limit = $plan?->limitFor($resource);
            $usage = $this->usage($clinic, $resource);

            $limits[$resource] = [
                'label' => $label,
                'limit' => $limit,
                'usage' => $usage,
                'remaining' => $limit === null ? null : max(0, $limit - $usage),
                'at_limit' => $limit !== null && $usage >= $limit,
            ];
        }

        $features = [];

        foreach (PlanFeature::cases() as $feature) {
            $features[$feature->value] = [
                'label' => $feature->label(),
                'description' => $feature->description(),
                'enabled' => $plan?->hasFeature($feature) ?? false,
            ];
        }

        return ['limits' => $limits, 'features' => $features];
    }

    /**
     * Reasons the clinic's current usage does not fit the plan (used to warn
     * before a downgrade).
     *
     * @return array<int, string>
     */
    public function overages(Clinic|int $clinic, Plan $plan): array
    {
        $messages = [];

        foreach (['doctors', 'staff', 'patients', 'users'] as $resource) {
            $limit = $plan->limitFor($resource);
            $usage = $this->usage($clinic, $resource);

            if ($limit !== null && $usage > $limit) {
                $messages[] = "You have {$usage} {$resource} but {$plan->name} allows {$limit}.";
            }
        }

        return $messages;
    }

    /**
     * The cheapest active plan that includes the feature, to suggest in
     * upgrade prompts.
     */
    public function cheapestPlanWith(PlanFeature $feature): ?Plan
    {
        return Plan::query()
            ->where('is_active', true)
            ->orderBy('price_monthly')
            ->get()
            ->first(fn (Plan $plan): bool => $plan->hasFeature($feature));
    }

    private function activeUsers(int $clinicId): Builder
    {
        return User::query()->where('clinic_id', $clinicId)->where('is_active', true);
    }
}
