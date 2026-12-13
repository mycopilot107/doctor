<?php

namespace App\Models;

use App\Traits\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;

class ClinicHoliday extends Model
{
    use BelongsToClinic;

    protected $fillable = [
        'clinic_id',
        'holiday_date',
        'title',
        'is_recurring_yearly',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'holiday_date' => 'date',
            'is_recurring_yearly' => 'boolean',
        ];
    }
}
