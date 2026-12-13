<?php

namespace App\Models;

use App\Traits\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;

class ClinicSetting extends Model
{
    use BelongsToClinic;

    protected $fillable = [
        'clinic_id',
        'key',
        'value',
        'type',
    ];
}
