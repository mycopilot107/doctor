<?php

namespace App\Models;

use App\Enums\NotificationEvent;
use App\Enums\WhatsAppMessageStatus;
use App\Traits\BelongsToClinic;
use Database\Factories\WhatsAppMessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsAppMessage extends Model
{
    /** @use HasFactory<WhatsAppMessageFactory> */
    use BelongsToClinic, HasFactory;

    protected $table = 'whatsapp_messages';

    protected $fillable = [
        'clinic_id',
        'patient_id',
        'doctor_id',
        'appointment_id',
        'followup_id',
        'invoice_id',
        'event',
        'recipient',
        'template_name',
        'language',
        'variables',
        'body',
        'status',
        'status_reason',
        'wamid',
        'error_code',
        'dedupe_key',
        'queued_at',
        'sent_at',
        'delivered_at',
        'read_at',
        'failed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => NotificationEvent::class,
            'status' => WhatsAppMessageStatus::class,
            'variables' => 'array',
            'queued_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function followup(): BelongsTo
    {
        return $this->belongsTo(Followup::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * "+91 98765 43210" style label; the stored value is digits only.
     */
    public function recipientLabel(): string
    {
        return $this->recipient === null ? '-' : '+'.$this->recipient;
    }
}
