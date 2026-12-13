<?php

namespace App\Console\Commands;

use App\Enums\AppointmentStatus;
use App\Jobs\SendAppointmentReminderJob;
use App\Models\Appointment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class DispatchAppointmentRemindersCommand extends Command
{
    protected $signature = 'appointments:dispatch-reminders';

    protected $description = 'Queue FCM reminders for appointments scheduled today';

    public function handle(): int
    {
        $count = 0;

        Appointment::withoutGlobalScopes()
            ->whereOnDate('appointment_date', now()->toDateString())
            ->whereIn('status', [
                AppointmentStatus::Scheduled->value,
                AppointmentStatus::CheckedIn->value,
            ])
            ->orderBy('id')
            ->chunkById(100, function ($appointments) use (&$count): void {
                foreach ($appointments as $appointment) {
                    // The command runs hourly; push each appointment once per day.
                    if (! Cache::add("appointment-push-reminder:{$appointment->id}:".today()->toDateString(), true, now()->endOfDay())) {
                        continue;
                    }

                    SendAppointmentReminderJob::dispatch($appointment->id);
                    $count++;
                }
            });

        $this->info("Queued {$count} appointment reminder(s).");

        return self::SUCCESS;
    }
}
