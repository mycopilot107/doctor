<?php

namespace App\Services\Notification;

use App\Enums\NotificationEvent;
use App\Jobs\ProcessWhatsAppEventJob;
use App\Jobs\SendDoctorPushJob;
use App\Models\Appointment;
use App\Models\Followup;
use App\Models\Invoice;
use App\Models\WhatsAppMessage;
use Throwable;

/**
 * Entry point used by the domain services. Everything is queued after the
 * surrounding transaction commits, and a notification problem never breaks
 * the booking or payment that triggered it.
 */
class NotificationDispatcher
{
    public function __construct(private readonly WhatsAppNotificationService $whatsApp) {}

    public function appointmentBooked(Appointment $appointment): void
    {
        $this->safely(function () use ($appointment): void {
            ProcessWhatsAppEventJob::dispatch(NotificationEvent::AppointmentConfirmation->value, $appointment->id)->afterCommit();
            SendDoctorPushJob::dispatch('appointment_booked', $appointment->id)->afterCommit();
        });
    }

    public function appointmentRescheduled(Appointment $appointment, string $previousDate, ?string $previousSlot): void
    {
        $this->safely(function () use ($appointment, $previousDate, $previousSlot): void {
            ProcessWhatsAppEventJob::dispatch(NotificationEvent::AppointmentRescheduled->value, $appointment->id, [
                'previous_date' => $previousDate,
                'previous_slot' => $previousSlot,
                'version' => now()->getTimestamp(),
            ])->afterCommit();
            SendDoctorPushJob::dispatch('appointment_rescheduled', $appointment->id)->afterCommit();
        });
    }

    public function appointmentCancelled(Appointment $appointment): void
    {
        $this->safely(function () use ($appointment): void {
            ProcessWhatsAppEventJob::dispatch(NotificationEvent::AppointmentCancellation->value, $appointment->id)->afterCommit();
            SendDoctorPushJob::dispatch('appointment_cancelled', $appointment->id)->afterCommit();
        });
    }

    /**
     * Queue a reminder unless one was already queued or sent for this slot.
     */
    public function appointmentReminderDue(Appointment $appointment): bool
    {
        $context = ['slot' => $appointment->appointment_date->toDateString().' '.($appointment->slotLabel() ?? '')];
        $key = $this->whatsApp->dedupeKey(NotificationEvent::AppointmentReminder, (string) $appointment->id, $context);

        if (WhatsAppMessage::withoutGlobalScopes()->where('dedupe_key', $key)->exists()) {
            return false;
        }

        ProcessWhatsAppEventJob::dispatch(NotificationEvent::AppointmentReminder->value, $appointment->id, $context);

        return true;
    }

    public function followupReminderDue(Followup $followup): bool
    {
        $key = $this->whatsApp->dedupeKey(
            NotificationEvent::FollowupReminder,
            $followup->id.':'.$followup->followup_date->toDateString(),
            [],
        );

        if (WhatsAppMessage::withoutGlobalScopes()->where('dedupe_key', $key)->exists()) {
            return false;
        }

        ProcessWhatsAppEventJob::dispatch(NotificationEvent::FollowupReminder->value, $followup->id);

        return true;
    }

    public function paymentReceived(Invoice $invoice): void
    {
        $this->safely(function () use ($invoice): void {
            ProcessWhatsAppEventJob::dispatch(NotificationEvent::PaymentReceipt->value, $invoice->id)->afterCommit();
        });
    }

    private function safely(callable $dispatch): void
    {
        try {
            $dispatch();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
