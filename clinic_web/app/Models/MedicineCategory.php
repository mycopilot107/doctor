<?php

namespace App\Models;

use App\Traits\BelongsToClinicOrGlobal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MedicineCategory extends Model
{
    use BelongsToClinicOrGlobal, SoftDeletes;

    protected $fillable = [
        'clinic_id',
        'name',
        'description',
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

    public function medicines(): HasMany
    {
        return $this->hasMany(Medicine::class);
    }
}
