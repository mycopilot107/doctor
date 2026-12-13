<?php

namespace App\Models;

use App\Enums\ConsentStatus;
use App\Traits\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Patient extends Model
{
    use BelongsToClinic, SoftDeletes;

    public const GENDERS = ['male', 'female', 'other'];

    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    public const ID_PROOF_TYPES = [
        'aadhaar' => 'Aadhaar',
        'pan' => 'PAN',
        'passport' => 'Passport',
        'driving_licence' => 'Driving licence',
        'voter_id' => 'Voter ID',
        'other' => 'Other',
    ];

    protected $fillable = [
        'clinic_id',
        'uhid',
        'name',
        'mobile',
        'email',
        'dob',
        'gender',
        'blood_group',
        'address',
        'emergency_contact_name',
        'emergency_contact_mobile',
        'id_proof_type',
        'id_proof_number',
        'notes',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dob' => 'date',
            'whatsapp_consent_status' => ConsentStatus::class,
            'whatsapp_consent_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function getAgeAttribute(): ?int
    {
        return $this->dob?->age;
    }

    public function notificationConsents(): HasMany
    {
        return $this->hasMany(PatientNotificationConsent::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function consultations(): HasMany
    {
        return $this->hasMany(Consultation::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(PatientDocument::class);
    }

    public function medicalHistories(): HasMany
    {
        return $this->hasMany(PatientMedicalHistory::class);
    }

    public function allergies(): HasMany
    {
        return $this->hasMany(PatientAllergy::class);
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(PatientFeedback::class);
    }

    public function followups(): HasMany
    {
        return $this->hasMany(Followup::class);
    }
}
