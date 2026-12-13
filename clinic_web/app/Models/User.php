<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Per-instance cache for permissionNames().
     *
     * @var array<int, string>|null
     */
    protected ?array $permissionCache = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'mobile',
        'password',
        'clinic_id',
        'role',
        'is_active',
        'mobile_verified_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'mobile_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    public function clinicUsers(): HasMany
    {
        return $this->hasMany(ClinicUser::class);
    }

    /**
     * Every clinic membership of this user, regardless of the active tenant.
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(ClinicUser::class)->withoutGlobalScope('clinic');
    }

    public function doctorProfile(): HasOne
    {
        return $this->hasOne(Doctor::class)->withoutGlobalScope('clinic');
    }

    public function staffProfile(): HasOne
    {
        return $this->hasOne(Staff::class)->withoutGlobalScope('clinic');
    }

    /**
     * Permission names granted to this user's role (via role_permissions).
     *
     * @return array<int, string>
     */
    public function permissionNames(): array
    {
        if ($this->permissionCache === null) {
            $this->permissionCache = Cache::remember(
                self::permissionCacheKey($this->role->value),
                now()->addMinutes(10),
                fn (): array => Permission::query()
                    ->join('role_permissions', 'role_permissions.permission_id', '=', 'permissions.id')
                    ->join('roles', 'roles.id', '=', 'role_permissions.role_id')
                    ->where('roles.slug', $this->role->value)
                    ->pluck('permissions.name')
                    ->all(),
            );
        }

        return $this->permissionCache;
    }

    public static function permissionCacheKey(string $roleSlug): string
    {
        return "role-permissions:{$roleSlug}";
    }

    /**
     * Whether the user's role has the given permission. Super admins hold all.
     */
    public function hasPermission(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return in_array($permission, $this->permissionNames(), true);
    }

    /**
     * Whether the given tenant record belongs to this user's clinic.
     */
    public function inSameClinic(Model $model): bool
    {
        return $this->clinic_id !== null
            && (int) $this->clinic_id === (int) $model->getAttribute('clinic_id');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    public function isClinicOwner(): bool
    {
        return $this->role === UserRole::ClinicOwner;
    }

    public function isDoctor(): bool
    {
        return $this->role === UserRole::Doctor;
    }

    public function isReceptionist(): bool
    {
        return $this->role === UserRole::Receptionist;
    }

    public function isClinicAssistant(): bool
    {
        return $this->role === UserRole::ClinicAssistant;
    }
}
