<?php

namespace App\Models;

use App\Enums\ConsentStatus;
use App\Traits\BelongsToClinic;
use Database\Factories\PatientNotificationConsentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only consent history. The current state is mirrored on
 * patients.whatsapp_consent_status by PatientConsentService.
 */
class PatientNotificationConsent extends Model
{
    /** @use HasFactory<PatientNotificationConsentFactory> */
    use BelongsToClinic, HasFactory;

    public const SOURCES = [
        'registration' => 'At registration',
        'clinic_staff' => 'Recorded by clinic staff',
        'patient_reply' => 'Patient replied on WhatsApp',
    ];

    protected $fillable = [
        'clinic_id',
        'patient_id',
        'channel',
        'status',
        'source',
        'recorded_by',
        'notes',
        'recorded_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ConsentStatus::class,
            'recorded_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
