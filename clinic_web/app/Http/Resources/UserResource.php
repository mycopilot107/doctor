<?php

namespace App\Http\Resources;

use App\Models\ClinicUser;
use App\Models\Doctor;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'mobile' => $this->mobile,
            'role' => $this->role->value,
            'role_label' => $this->role->label(),
            'is_active' => $this->is_active,
            'mobile_verified_at' => $this->mobile_verified_at?->toIso8601String(),
            'clinic_id' => $this->clinic_id,
            'clinic' => $this->whenLoaded('clinic', fn () => $this->clinic === null ? null : [
                'id' => $this->clinic->id,
                'name' => $this->clinic->name,
                'slug' => $this->clinic->slug,
                'status' => $this->clinic->status->value,
                'phone' => $this->clinic->phone,
                'address' => $this->clinic->address,
                'timings' => $this->clinic->timings,
                'default_consultation_fee' => $this->clinic->default_consultation_fee,
                'logo_url' => $this->clinic->logoUrl(),
            ]),
            'permissions' => $this->permissionList(),
            'doctor_profile' => $this->doctorProfilePayload(),
            'memberships' => self::membershipsFor($this->resource),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function permissionList(): array
    {
        $names = $this->isSuperAdmin()
            ? Permission::query()->pluck('name')->all()
            : $this->permissionNames();

        sort($names);

        return array_values($names);
    }

    /**
     * @return array{id: int, specialization: string|null, qualification: string|null, registration_no: string|null, consultation_fee: string|null, slot_duration_minutes: int|null}|null
     */
    private function doctorProfilePayload(): ?array
    {
        if ($this->clinic_id === null) {
            return null;
        }

        $doctor = Doctor::query()
            ->withoutGlobalScope('clinic')
            ->where('user_id', $this->id)
            ->where('clinic_id', $this->clinic_id)
            ->first();

        if ($doctor === null) {
            return null;
        }

        return [
            'id' => $doctor->id,
            'specialization' => $doctor->specialization,
            'qualification' => $doctor->qualification,
            'registration_no' => $doctor->registration_no,
            'consultation_fee' => $doctor->consultation_fee,
            'slot_duration_minutes' => $doctor->slot_duration_minutes,
        ];
    }

    /**
     * Active clinic memberships of a user, primary first.
     *
     * @return array<int, array{clinic_id: int, clinic_name: string|null, role_slug: string|null, is_primary: bool, is_current: bool}>
     */
    public static function membershipsFor(User $user): array
    {
        return $user->memberships()
            ->where('is_active', true)
            ->with(['clinic', 'role'])
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get()
            ->map(fn (ClinicUser $membership): array => [
                'clinic_id' => (int) $membership->clinic_id,
                'clinic_name' => $membership->clinic?->name,
                'role_slug' => $membership->role?->slug,
                'is_primary' => (bool) $membership->is_primary,
                'is_current' => (int) $membership->clinic_id === (int) $user->clinic_id,
            ])
            ->all();
    }
}
