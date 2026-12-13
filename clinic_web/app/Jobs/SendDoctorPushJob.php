<?php

namespace App\Jobs;

use App\Models\Appointment;
use App\Models\ClinicNotificationSetting;
use App\Models\DeviceToken;
use App\Services\Notification\FcmService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Firebase push to the treating doctor's devices about an appointment
 * change. Carries the patient name and time only, never clinical content.
 */
class SendDoctorPushJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    public const TYPES = [
        'appointment_booked' => 'New appointment',
        'appointment_rescheduled' => 'Appointment rescheduled',
        'appointment_cancelled' => 'Appointment cancelled',
    ];

    public function __construct(public string $type, public int $appointmentId) {}

    public function handle(FcmService $fcm): void
    {
        $appointment = Appointment::withoutGlobalScopes()
            ->with(['patient'])
            ->find($this->appointmentId);

        if ($appointment === null || $appointment->doctor_id === null || ! isset(self::TYPES[$this->type])) {
            return;
        }

        if (! ClinicNotificationSetting::forClinic($appointment->clinic_id)->push_enabled) {
            return;
        }

        $tokens = DeviceToken::withoutGlobalScopes()
            ->where('user_id', $appointment->doctor_id)
            ->get();

        if ($tokens->isEmpty()) {
            return;
        }

        $patientName = $appointment->patient?->name ?? 'Patient';
        $when = trim($appointment->appointment_date?->format('d M Y').' '.($appointment->slotLabel() ?? ''));

        $fcm->send(
            $tokens,
            self::TYPES[$this->type],
            "{$patientName} — {$when}",
            [
                'type' => $this->type,
                'appointment_id' => (string) $appointment->id,
            ],
        );
    }
}
