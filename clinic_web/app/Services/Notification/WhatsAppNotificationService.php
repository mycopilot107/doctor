<?php

namespace App\Services\Notification;

use App\Enums\AppointmentStatus;
use App\Enums\ConsentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\NotificationEvent;
use App\Enums\PlanFeature;
use App\Enums\WhatsAppMessageStatus;
use App\Exceptions\WhatsAppApiException;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Followup;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Services\Subscription\PlanAccessService;
use App\Support\PhoneNumber;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Decides whether a patient-facing WhatsApp message may be sent and sends it
 * through the official Cloud API using an approved template.
 *
 * Template variables are limited to NotificationEvent::VARIABLES, so no
 * diagnosis, clinical notes or prescription content can reach WhatsApp.
 */
class WhatsAppNotificationService
{
    /**
     * Reasons that mean "this clinic is not using WhatsApp for this event".
     * They are not logged; every other reason is recorded as a skipped message.
     *
     * @var array<int, string>
     */
    private const SILENT_REASONS = ['whatsapp_not_configured', 'plan_feature_unavailable', 'clinic_disabled', 'event_disabled'];

    public function __construct(
        private readonly WhatsAppCloudService $client,
        private readonly NotificationSettingsService $settings,
        private readonly PlanAccessService $plans,
    ) {}

    /**
     * Why a message cannot be sent right now, or null when it can.
     */
    public function skipReason(int $clinicId, NotificationEvent $event, ?Patient $patient): ?string
    {
        if (! $this->client->isConfigured()) {
            return 'whatsapp_not_configured';
        }

        if (! $this->plans->hasFeature($clinicId, PlanFeature::WhatsAppReminders)) {
            return 'plan_feature_unavailable';
        }

        $settings = $this->settings->settings($clinicId);

        if (! $settings->whatsapp_enabled) {
            return 'clinic_disabled';
        }

        if (! $settings->isEventEnabled($event)) {
            return 'event_disabled';
        }

        if ($patient === null) {
            return 'no_patient';
        }

        if ($patient->whatsapp_consent_status === ConsentStatus::OptedOut) {
            return 'patient_opted_out';
        }

        if ($patient->whatsapp_consent_status !== ConsentStatus::OptedIn) {
            return 'no_consent';
        }

        if (PhoneNumber::toWhatsAppId($patient->mobile) === null) {
            return 'invalid_mobile';
        }

        $template = $this->settings->template($clinicId, $event);

        if ($template === null || ! $template->isApproved()) {
            return 'template_not_approved';
        }

        return null;
    }

    public function isSilentReason(string $reason): bool
    {
        return in_array($reason, self::SILENT_REASONS, true);
    }

    /**
     * Process one notification event. Safe to call repeatedly: a message
     * that was already sent for the same event is never sent twice.
     *
     * @param  array<string, mixed>  $context  previous_date, previous_slot, version
     *
     * @throws WhatsAppApiException when the send failed transiently and may be retried
     */
    public function handle(NotificationEvent $event, int $subjectId, array $context = [], bool $isFinalAttempt = true): ?WhatsAppMessage
    {
        $subject = $this->loadSubject($event, $subjectId);

        if ($subject === null) {
            return null;
        }

        ['clinic' => $clinic, 'patient' => $patient, 'doctor' => $doctor, 'appointment' => $appointment, 'followup' => $followup, 'invoice' => $invoice, 'dedupe' => $dedupe] = $subject;

        $dedupeKey = $this->dedupeKey($event, $dedupe, $context);
        $existing = WhatsAppMessage::withoutGlobalScopes()->where('dedupe_key', $dedupeKey)->first();

        if ($existing !== null) {
            return $existing->status === WhatsAppMessageStatus::Queued
                ? $this->deliver($existing, $isFinalAttempt)
                : $existing;
        }

        $reason = $this->skipReason($clinic->id, $event, $patient);

        if ($reason !== null && $this->isSilentReason($reason)) {
            return null;
        }

        $attributes = [
            'clinic_id' => $clinic->id,
            'patient_id' => $patient?->id,
            'doctor_id' => $doctor?->id,
            'appointment_id' => $appointment?->id,
            'followup_id' => $followup?->id,
            'invoice_id' => $invoice?->id,
            'event' => $event,
            'recipient' => PhoneNumber::toWhatsAppId($patient?->mobile),
            'variables' => $patient === null ? [] : $this->variables($clinic, $patient, $doctor, $appointment, $followup, $invoice, $context),
            'queued_at' => now(),
        ];

        if ($reason !== null) {
            return WhatsAppMessage::withoutGlobalScopes()->create($attributes + [
                'status' => WhatsAppMessageStatus::Skipped,
                'status_reason' => $reason,
            ]);
        }

        try {
            $message = WhatsAppMessage::withoutGlobalScopes()->create($attributes + [
                'status' => WhatsAppMessageStatus::Queued,
                'dedupe_key' => $dedupeKey,
            ]);
        } catch (UniqueConstraintViolationException) {
            return WhatsAppMessage::withoutGlobalScopes()->where('dedupe_key', $dedupeKey)->first();
        }

        return $this->deliver($message, $isFinalAttempt);
    }

    /**
     * Send a queued message. Consent and template approval are re-checked at
     * send time, so an opt-out recorded after queuing is honoured.
     *
     * @throws WhatsAppApiException when the failure is transient and this is not the final attempt
     */
    public function deliver(WhatsAppMessage $message, bool $isFinalAttempt = true): WhatsAppMessage
    {
        $patient = Patient::withoutGlobalScopes()->find($message->patient_id);
        $reason = $this->skipReason($message->clinic_id, $message->event, $patient);

        if ($reason !== null) {
            $message->update([
                'status' => WhatsAppMessageStatus::Skipped,
                'status_reason' => $reason,
                'dedupe_key' => null,
            ]);

            return $message;
        }

        $template = $this->settings->template($message->clinic_id, $message->event);
        $values = array_map('strval', $message->variables ?? []);

        $message->update([
            'template_name' => $template->template_name,
            'language' => $template->language,
            'body' => $template->render($values),
        ]);

        try {
            $wamid = $this->client->sendTemplate(
                (string) $message->recipient,
                $template->template_name,
                $template->language,
                array_map(fn (string $key): string => $values[$key] ?? '', $template->variableKeys()),
            );
        } catch (WhatsAppApiException $e) {
            if ($e->retryable && ! $isFinalAttempt) {
                throw $e;
            }

            $message->update([
                'status' => WhatsAppMessageStatus::Failed,
                'status_reason' => $e->getMessage(),
                'error_code' => $e->errorCode,
                'failed_at' => now(),
            ]);

            return $message;
        }

        $message->update([
            'status' => WhatsAppMessageStatus::Sent,
            'wamid' => $wamid,
            'sent_at' => now(),
            'status_reason' => null,
            'error_code' => null,
        ]);

        return $message;
    }

    /**
     * @return array{clinic: Clinic, patient: ?Patient, doctor: ?User, appointment: ?Appointment, followup: ?Followup, invoice: ?Invoice, dedupe: string}|null
     */
    private function loadSubject(NotificationEvent $event, int $subjectId): ?array
    {
        $base = ['patient' => null, 'doctor' => null, 'appointment' => null, 'followup' => null, 'invoice' => null];

        switch ($event) {
            case NotificationEvent::FollowupReminder:
                $followup = Followup::withoutGlobalScopes()->with(['patient', 'doctor', 'clinic'])->find($subjectId);

                if ($followup === null || $followup->trashed() || $followup->status !== 'pending' || $followup->clinic === null) {
                    return null;
                }

                return ['clinic' => $followup->clinic, 'patient' => $followup->patient, 'doctor' => $followup->doctor, 'followup' => $followup, 'dedupe' => $followup->id.':'.$followup->followup_date->toDateString()] + $base;

            case NotificationEvent::PaymentReceipt:
                $invoice = Invoice::withoutGlobalScopes()->with(['patient', 'clinic'])->find($subjectId);

                if ($invoice === null || $invoice->status !== InvoiceStatus::Paid || $invoice->clinic === null) {
                    return null;
                }

                return ['clinic' => $invoice->clinic, 'patient' => $invoice->patient, 'invoice' => $invoice, 'dedupe' => (string) $invoice->id] + $base;

            default:
                $appointment = Appointment::withoutGlobalScopes()->with(['patient', 'doctor', 'clinic'])->find($subjectId);

                if ($appointment === null || $appointment->trashed() || $appointment->clinic === null || ! $this->appointmentMatchesEvent($appointment, $event)) {
                    return null;
                }

                return ['clinic' => $appointment->clinic, 'patient' => $appointment->patient, 'doctor' => $appointment->doctor, 'appointment' => $appointment, 'dedupe' => (string) $appointment->id] + $base;
        }
    }

    private function appointmentMatchesEvent(Appointment $appointment, NotificationEvent $event): bool
    {
        return match ($event) {
            NotificationEvent::AppointmentConfirmation => $appointment->status === AppointmentStatus::Scheduled && $appointment->visit_type !== 'walk_in',
            NotificationEvent::AppointmentReminder, NotificationEvent::AppointmentRescheduled => $appointment->status === AppointmentStatus::Scheduled,
            NotificationEvent::AppointmentCancellation => $appointment->status === AppointmentStatus::Cancelled,
            default => false,
        };
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function dedupeKey(NotificationEvent $event, string $subject, array $context): string
    {
        return match ($event) {
            // A reminder is tied to the slot, so a rescheduled visit is reminded again.
            NotificationEvent::AppointmentReminder => $event->value.':'.$subject.':'.($context['slot'] ?? ''),
            NotificationEvent::AppointmentRescheduled => $event->value.':'.$subject.':'.($context['version'] ?? ''),
            default => $event->value.':'.$subject,
        };
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, string>
     */
    private function variables(Clinic $clinic, Patient $patient, ?User $doctor, ?Appointment $appointment, ?Followup $followup, ?Invoice $invoice, array $context): array
    {
        $doctorName = $doctor === null ? 'the doctor' : (str_starts_with(strtolower($doctor->name), 'dr') ? $doctor->name : 'Dr. '.$doctor->name);

        return [
            'patient_name' => $patient->name,
            'clinic_name' => $clinic->name,
            'clinic_phone' => $clinic->phone ?: 'the clinic',
            'doctor_name' => $doctorName,
            'appointment_date' => $appointment?->appointment_date?->format('d M Y') ?? '',
            'appointment_time' => $this->formatSlot($appointment?->slot_time),
            'previous_date' => isset($context['previous_date']) ? Carbon::parse($context['previous_date'])->format('d M Y') : '',
            'previous_time' => $this->formatSlot($context['previous_slot'] ?? null),
            'token_number' => (string) ($appointment?->token_number ?? ''),
            'followup_date' => $followup?->followup_date?->format('d M Y') ?? '',
            'receipt_no' => (string) ($invoice?->receipt_no ?? ''),
            'amount' => $invoice === null ? '' : number_format((float) $invoice->amount_paid, 2),
        ];
    }

    private function formatSlot(?string $slot): string
    {
        if ($slot === null || $slot === '') {
            return 'as per queue';
        }

        return Carbon::createFromFormat('H:i', substr($slot, 0, 5))->format('h:i A');
    }
}
