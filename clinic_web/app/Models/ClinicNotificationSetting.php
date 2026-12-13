<?php

namespace App\Models;

use App\Enums\NotificationEvent;
use App\Traits\BelongsToClinic;
use Database\Factories\ClinicNotificationSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClinicNotificationSetting extends Model
{
    /** @use HasFactory<ClinicNotificationSettingFactory> */
    use BelongsToClinic, HasFactory;

    protected $fillable = [
        'clinic_id',
        'whatsapp_enabled',
        'push_enabled',
        'events',
        'appointment_reminder_hours',
        'followup_reminder_days',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'whatsapp_enabled' => 'boolean',
            'push_enabled' => 'boolean',
            'events' => 'array',
            'appointment_reminder_hours' => 'integer',
            'followup_reminder_days' => 'integer',
        ];
    }

    /**
     * Settings row for a clinic, created with defaults on first use. Safe to
     * call from queued jobs (no tenant context).
     */
    public static function forClinic(int $clinicId): self
    {
        return static::withoutGlobalScopes()->firstOrCreate(
            ['clinic_id' => $clinicId],
            ['whatsapp_enabled' => false, 'push_enabled' => true],
        );
    }

    public function isEventEnabled(NotificationEvent $event): bool
    {
        return (bool) ($this->events[$event->value] ?? true);
    }
}
