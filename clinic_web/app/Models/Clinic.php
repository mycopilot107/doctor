<?php

namespace App\Models;

use App\Enums\ClinicStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Clinic extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'phone',
        'email',
        'gstin',
        'address',
        'logo_path',
        'website',
        'timings',
        'default_consultation_fee',
        'gst_percent',
        'gst_enabled',
        'status',
        'timezone',
        'currency',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ClinicStatus::class,
            'timings' => 'array',
            'default_consultation_fee' => 'decimal:2',
            'gst_percent' => 'decimal:2',
            'gst_enabled' => 'boolean',
        ];
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path === null ? null : Storage::disk('public')->url($this->logo_path);
    }

    /**
     * Weekday keys used in the `timings` JSON, Monday first.
     *
     * @return array<string, string>
     */
    public static function weekdayLabels(): array
    {
        return [
            'mon' => 'Monday',
            'tue' => 'Tuesday',
            'wed' => 'Wednesday',
            'thu' => 'Thursday',
            'fri' => 'Friday',
            'sat' => 'Saturday',
            'sun' => 'Sunday',
        ];
    }

    /**
     * GST percent that applies to new invoices (0 when GST is disabled).
     */
    public function effectiveTaxPercent(): float
    {
        return $this->gst_enabled ? (float) $this->gst_percent : 0.0;
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class)->withoutGlobalScope('clinic');
    }

    public function clinicUsers(): HasMany
    {
        return $this->hasMany(ClinicUser::class)->withoutGlobalScope('clinic');
    }

    public function departments(): HasMany
    {
        return $this->hasMany(ClinicDepartment::class)->withoutGlobalScope('clinic');
    }

    public function doctors(): HasMany
    {
        return $this->hasMany(Doctor::class)->withoutGlobalScope('clinic');
    }

    public function staff(): HasMany
    {
        return $this->hasMany(Staff::class)->withoutGlobalScope('clinic');
    }

    public function settings(): HasMany
    {
        return $this->hasMany(ClinicSetting::class)->withoutGlobalScope('clinic');
    }

    public function holidays(): HasMany
    {
        return $this->hasMany(ClinicHoliday::class)->withoutGlobalScope('clinic');
    }

    public function patients(): HasMany
    {
        return $this->hasMany(Patient::class)->withoutGlobalScope('clinic');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class)->withoutGlobalScope('clinic');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->withoutGlobalScope('clinic');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->withoutGlobalScope('clinic');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class)->withoutGlobalScope('clinic');
    }

    public function followups(): HasMany
    {
        return $this->hasMany(Followup::class)->withoutGlobalScope('clinic');
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(PatientFeedback::class)->withoutGlobalScope('clinic');
    }
}
