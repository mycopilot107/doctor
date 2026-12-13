<?php

namespace App\Jobs;

use App\Models\Appointment;
use App\Models\ClinicNotificationSetting;
use App\Models\DeviceToken;
use App\Services\Notification\FcmService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendAppointmentReminderJob implements ShouldQueue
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

    public function __construct(public int $appointmentId) {}

    public function handle(FcmService $fcm): void
    {
        $appointment = Appointment::withoutGlobalScopes()
            ->with(['patient', 'doctor'])
            ->find($this->appointmentId);

        if ($appointment === null || $appointment->doctor_id === null) {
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
        $date = $appointment->appointment_date?->format('d M Y') ?? '';
        $slot = $appointment->slotLabel() ?? '';

        $fcm->send(
            $tokens,
            'Appointment reminder',
            trim("{$patientName} — {$date} {$slot}"),
            [
                'type' => 'appointment_reminder',
                'appointment_id' => (string) $appointment->id,
            ],
        );
    }
}
