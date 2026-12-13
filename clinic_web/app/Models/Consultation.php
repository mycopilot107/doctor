<?php

namespace App\Models;

use App\Traits\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Consultation extends Model
{
    use BelongsToClinic, SoftDeletes;

    protected $fillable = [
        'clinic_id',
        'appointment_id',
        'patient_id',
        'doctor_id',
        'chief_complaint',
        'diagnosis',
        'notes',
    ];

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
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
     * The current prescription header for this consultation (the newest
     * version; amended originals are kept but superseded).
     */
    public function prescriptions(): HasOne
    {
        return $this->hasOne(Prescription::class)->latestOfMany();
    }

    /**
     * Every prescription version recorded for this consultation.
     */
    public function prescriptionVersions(): HasMany
    {
        return $this->hasMany(Prescription::class)->orderBy('id');
    }

    /**
     * Medicine lines of the current (draft or final) prescription.
     */
    public function prescriptionItems(): HasManyThrough
    {
        return $this->hasManyThrough(PrescriptionItem::class, Prescription::class)
            ->whereIn('prescriptions.status', [Prescription::STATUS_DRAFT, Prescription::STATUS_FINAL])
            ->orderBy('prescription_items.sort_order')
            ->orderBy('prescription_items.id');
    }
}
