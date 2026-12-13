<?php

namespace App\Models;

use App\Traits\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentToken extends Model
{
    use BelongsToClinic;

    protected $fillable = [
        'clinic_id',
        'appointment_id',
        'doctor_id',
        'token_date',
        'token_number',
        'status',
        'called_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token_date' => 'date',
            'token_number' => 'integer',
            'called_at' => 'datetime',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }
}
