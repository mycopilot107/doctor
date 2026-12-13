<?php

namespace App\Models;

use App\Traits\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Digital prescription header; medicines live in PrescriptionItem. All clinical
 * content is entered by the treating doctor. A prescription is a draft until
 * the doctor finalizes it; finalized prescriptions are never edited in place,
 * they are amended (a new prescription linked to the original).
 */
class Prescription extends Model
{
    use BelongsToClinic, SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_FINAL = 'final';

    public const STATUS_AMENDED = 'amended';

    public const STATUS_VOID = 'void';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_FINAL => 'Final',
        self::STATUS_AMENDED => 'Amended',
        self::STATUS_VOID => 'Void',
    ];

    protected $fillable = [
        'clinic_id',
        'prescription_no',
        'consultation_id',
        'patient_id',
        'doctor_id',
        'prescribed_at',
        'notes',
        'symptoms',
        'diagnosis',
        'clinical_notes',
        'lab_recommendations',
        'follow_up_date',
        'follow_up_instructions',
        'status',
        'amended_from_id',
        'amendment_reason',
        'doctor_signature_name',
        'finalized_at',
        'finalized_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prescribed_at' => 'datetime',
            'follow_up_date' => 'date',
            'finalized_at' => 'datetime',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function foodTimingLabels(): array
    {
        return [
            'before_food' => 'Before food',
            'after_food' => 'After food',
            'with_food' => 'With food',
            'anytime' => 'Anytime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PrescriptionItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    /**
     * The treating doctor's profile (qualification, registration number).
     */
    public function doctorProfile(): HasOneThrough
    {
        return $this->hasOneThrough(Doctor::class, User::class, 'id', 'user_id', 'doctor_id', 'id');
    }

    public function finalizedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    public function amendedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'amended_from_id')->withTrashed();
    }

    public function amendments(): HasMany
    {
        return $this->hasMany(self::class, 'amended_from_id');
    }

    public function audits(): HasMany
    {
        return $this->hasMany(PrescriptionAudit::class)->latest('id');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isFinal(): bool
    {
        return $this->status === self::STATUS_FINAL;
    }

    public function isAmended(): bool
    {
        return $this->status === self::STATUS_AMENDED;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'warning',
            self::STATUS_FINAL => 'success',
            self::STATUS_AMENDED => 'secondary',
            default => 'danger',
        };
    }

    /**
     * Only the treating doctor may amend, and only a finalized prescription.
     */
    public function canAmend(User $user): bool
    {
        return $this->isFinal()
            && $user->isDoctor()
            && $user->hasPermission('prescriptions.create')
            && $user->inSameClinic($this)
            && (int) $this->doctor_id === (int) $user->id;
    }
}
