<?php

namespace App\Models;

use App\Traits\BelongsToClinicOrGlobal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicineDosage extends Model
{
    use BelongsToClinicOrGlobal;

    protected $fillable = [
        'clinic_id',
        'medicine_id',
        'label',
        'frequency',
        'timing',
        'duration',
        'instructions',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }
}
