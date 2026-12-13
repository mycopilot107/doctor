<?php

namespace App\Models;

use App\Traits\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable trail of everything that happened to a prescription.
 */
class PrescriptionAudit extends Model
{
    use BelongsToClinic;

    protected $fillable = [
        'clinic_id',
        'prescription_id',
        'user_id',
        'action',
        'before',
        'after',
        'note',
        'ip_address',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
        ];
    }

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return match ($this->action) {
            'pdf_downloaded' => 'PDF downloaded',
            default => ucfirst($this->action),
        };
    }
}
