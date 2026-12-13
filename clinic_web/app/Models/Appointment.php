<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Models\AppointmentStatus as AppointmentStatusRecord;
use App\Traits\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Appointment extends Model
{
    use BelongsToClinic, SoftDeletes;

    protected $fillable = [
        'clinic_id',
        'patient_id',
        'doctor_id',
        'appointment_status_id',
        'department_id',
        'appointment_date',
        'slot_time',
        'status',
        'token_number',
        'notes',
        'visit_type',
        'checked_in_at',
        'completed_at',
        'created_by',
    ];

    /**
     * Keep the appointment_status_id lookup in step with the `status` string
     * (the enum-cast string stays the source of truth for existing code).
     */
    protected static function booted(): void
    {
        static::saving(function (Appointment $appointment): void {
            if ($appointment->status === null) {
                return;
            }

            if ($appointment->isDirty('status') || $appointment->appointment_status_id === null) {
                $statusId = AppointmentStatusRecord::query()
                    ->where('code', $appointment->status->value)
                    ->value('id');

                if ($statusId !== null) {
                    $appointment->appointment_status_id = $statusId;
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'appointment_date' => 'date',
            'status' => AppointmentStatus::class,
            'token_number' => 'integer',
            'checked_in_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    public function appointmentStatus(): BelongsTo
    {
        return $this->belongsTo(AppointmentStatusRecord::class, 'appointment_status_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(ClinicDepartment::class, 'department_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function consultation(): HasOne
    {
        return $this->hasOne(Consultation::class);
    }

    public function token(): HasOne
    {
        return $this->hasOne(AppointmentToken::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(AppointmentReminder::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function slotLabel(): ?string
    {
        return $this->slot_time === null ? null : substr((string) $this->slot_time, 0, 5);
    }
}
