<?php

namespace App\Models;

use App\Traits\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single prescribed medicine line. The medicine_* snapshot columns keep
 * history intact if the medicine master record changes or is removed.
 */
class PrescriptionItem extends Model
{
    use BelongsToClinic;

    protected $fillable = [
        'clinic_id',
        'prescription_id',
        'medicine_id',
        'medicine_name',
        'dosage',
        'frequency',
        'duration',
        'food_timing',
        'instructions',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function foodTimingLabel(): ?string
    {
        return Prescription::foodTimingLabels()[$this->food_timing] ?? null;
    }

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class)->withTrashed();
    }
}
