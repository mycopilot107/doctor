<?php

namespace App\Models;

use App\Traits\BelongsToClinicOrGlobal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Medicine extends Model
{
    use BelongsToClinicOrGlobal, SoftDeletes;

    protected $fillable = [
        'clinic_id',
        'medicine_category_id',
        'name',
        'generic_name',
        'brand_name',
        'form',
        'strength',
        'unit',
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

    public function category(): BelongsTo
    {
        return $this->belongsTo(MedicineCategory::class, 'medicine_category_id');
    }

    public function dosages(): HasMany
    {
        return $this->hasMany(MedicineDosage::class);
    }
}
