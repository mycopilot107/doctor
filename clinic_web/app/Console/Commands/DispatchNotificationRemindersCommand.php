<?php

namespace App\Console\Commands;

use App\Enums\AppointmentStatus;
use App\Enums\NotificationEvent;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\ClinicNotificationSetting;
use App\Models\Followup;
use App\Services\Notification\NotificationDispatcher;
use App\Services\Notification\WhatsAppNotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class DispatchNotificationRemindersCommand extends Command
{
    /** Local hour before which follow-up reminders are held back. */
    private const FOLLOWUP_SEND_FROM_HOUR = 9;

    /** Appointments without a slot are treated as starting at this local time. */
    private const DEFAULT_START_TIME = '09:00';

    protected $signature = 'notifications:dispatch-reminders';

    protected $description = 'Queue WhatsApp appointment and follow-up reminders that are due, per each clinic\'s timing settings';

    public function handle(NotificationDispatcher $dispatcher, WhatsAppNotificationService $whatsApp): int
    {
        $appointments = 0;
        $followups = 0;

        ClinicNotificationSetting::withoutGlobalScopes()
            ->where('whatsapp_enabled', true)
            ->get()
            ->each(function (ClinicNotificationSetting $settings) use ($dispatcher, $whatsApp, &$appointments, &$followups): void {
                $clinic = Clinic::find($settings->clinic_id);

                if ($clinic === null) {
                    return;
                }

                $timezone = $clinic->timezone ?: config('app.timezone');

                if ($settings->isEventEnabled(NotificationEvent::AppointmentReminder)) {
                    $appointments += $this->appointmentReminders($clinic, $settings, $timezone, $dispatcher, $whatsApp);
                }

                if ($settings->isEventEnabled(NotificationEvent::FollowupReminder)) {
                    $followups += $this->followupReminders($clinic, $settings, $timezone, $dispatcher, $whatsApp);
                }
            });

        $this->info("Queued {$appointments} appointment reminder(s) and {$followups} follow-up reminder(s).");

        return self::SUCCESS;
    }

    private function appointmentReminders(Clinic $clinic, ClinicNotificationSetting $settings, string $timezone, NotificationDispatcher $dispatcher, WhatsAppNotificationService $whatsApp): int
    {
        $now = Carbon::now($timezone);
        $count = 0;

        Appointment::withoutGlobalScopes()
            ->with('patient')
            ->where('clinic_id', $clinic->id)
            ->where('status', AppointmentStatus::Scheduled->value)
            ->whereDateFrom('appointment_date', $now->copy()->toDateString())
            ->whereDateTo('appointment_date', $now->copy()->addHours($settings->appointment_reminder_hours)->toDateString())
            ->orderBy('id')
            ->chunkById(100, function ($appointments) use ($clinic, $settings, $timezone, $now, $dispatcher, $whatsApp, &$count): void {
                foreach ($appointments as $appointment) {
                    $startsAt = Carbon::parse(
                        $appointment->appointment_date->toDateString().' '.($appointment->slotLabel() ?? self::DEFAULT_START_TIME),
                        $timezone,
                    );

                    $isDue = $startsAt->isFuture()
                        && $now->greaterThanOrEqualTo($startsAt->copy()->subHours($settings->appointment_reminder_hours));

                    if (! $isDue || $whatsApp->skipReason($clinic->id, NotificationEvent::AppointmentReminder, $appointment->patient) !== null) {
                        continue;
                    }

                    if ($dispatcher->appointmentReminderDue($appointment)) {
                        $count++;
                    }
                }
            });

        return $count;
    }

    private function followupReminders(Clinic $clinic, ClinicNotificationSetting $settings, string $timezone, NotificationDispatcher $dispatcher, WhatsAppNotificationService $whatsApp): int
    {
        $now = Carbon::now($timezone);

        if ($now->hour < self::FOLLOWUP_SEND_FROM_HOUR) {
            return 0;
        }

        $count = 0;

        Followup::withoutGlobalScopes()
            ->with('patient')
            ->where('clinic_id', $clinic->id)
            ->where('status', 'pending')
            ->whereOnDate('followup_date', $now->copy()->addDays($settings->followup_reminder_days)->toDateString())
            ->orderBy('id')
            ->chunkById(100, function ($followups) use ($clinic, $dispatcher, $whatsApp, &$count): void {
                foreach ($followups as $followup) {
                    if ($whatsApp->skipReason($clinic->id, NotificationEvent::FollowupReminder, $followup->patient) !== null) {
                        continue;
                    }

                    if ($dispatcher->followupReminderDue($followup)) {
                        $count++;
                    }
                }
            });

        return $count;
    }
}
