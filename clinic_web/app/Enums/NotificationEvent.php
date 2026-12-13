<?php

namespace App\Enums;

/**
 * Patient-facing WhatsApp events. Template bodies use named {{placeholders}}
 * limited to NotificationEvent::VARIABLES; clinical data (diagnosis, notes,
 * prescription content) is deliberately not available as a variable.
 */
enum NotificationEvent: string
{
    case AppointmentConfirmation = 'appointment_confirmation';
    case AppointmentReminder = 'appointment_reminder';
    case AppointmentCancellation = 'appointment_cancellation';
    case AppointmentRescheduled = 'appointment_rescheduled';
    case FollowupReminder = 'followup_reminder';
    case PaymentReceipt = 'payment_receipt';

    /**
     * Whitelist of values a template may reference.
     *
     * @var array<string, string>
     */
    public const VARIABLES = [
        'patient_name' => 'Patient name',
        'clinic_name' => 'Clinic name',
        'clinic_phone' => 'Clinic phone',
        'doctor_name' => 'Doctor name',
        'appointment_date' => 'Appointment date',
        'appointment_time' => 'Appointment time',
        'previous_date' => 'Previous appointment date',
        'previous_time' => 'Previous appointment time',
        'token_number' => 'Queue token number',
        'followup_date' => 'Follow-up date',
        'receipt_no' => 'Receipt number',
        'amount' => 'Amount paid (INR)',
    ];

    public function label(): string
    {
        return match ($this) {
            self::AppointmentConfirmation => 'Appointment confirmation',
            self::AppointmentReminder => 'Appointment reminder',
            self::AppointmentCancellation => 'Appointment cancellation',
            self::AppointmentRescheduled => 'Appointment rescheduled',
            self::FollowupReminder => 'Follow-up reminder',
            self::PaymentReceipt => 'Payment receipt',
        };
    }

    public function defaultTemplateName(): string
    {
        return match ($this) {
            self::AppointmentConfirmation => 'clinic_appointment_confirmation',
            self::AppointmentReminder => 'clinic_appointment_reminder',
            self::AppointmentCancellation => 'clinic_appointment_cancellation',
            self::AppointmentRescheduled => 'clinic_appointment_rescheduled',
            self::FollowupReminder => 'clinic_followup_reminder',
            self::PaymentReceipt => 'clinic_payment_receipt',
        };
    }

    public function defaultBody(): string
    {
        return match ($this) {
            self::AppointmentConfirmation => 'Hello {{patient_name}}, your appointment at {{clinic_name}} with {{doctor_name}} is confirmed for {{appointment_date}}, {{appointment_time}}. Token no: {{token_number}}. Reply STOP to opt out.',
            self::AppointmentReminder => 'Hello {{patient_name}}, this is a reminder of your appointment at {{clinic_name}} with {{doctor_name}} on {{appointment_date}}, {{appointment_time}}. Reply STOP to opt out.',
            self::AppointmentCancellation => 'Hello {{patient_name}}, your appointment at {{clinic_name}} on {{appointment_date}}, {{appointment_time}} has been cancelled. Please call {{clinic_phone}} to book a new slot. Reply STOP to opt out.',
            self::AppointmentRescheduled => 'Hello {{patient_name}}, your appointment at {{clinic_name}} has been moved from {{previous_date}}, {{previous_time}} to {{appointment_date}}, {{appointment_time}} with {{doctor_name}}. Reply STOP to opt out.',
            self::FollowupReminder => 'Hello {{patient_name}}, this is a reminder from {{clinic_name}} about your follow-up visit on {{followup_date}}. Please call {{clinic_phone}} to book your slot. Reply STOP to opt out.',
            self::PaymentReceipt => 'Hello {{patient_name}}, we have received your payment of Rs. {{amount}} at {{clinic_name}}. Receipt no: {{receipt_no}}. Thank you. Reply STOP to opt out.',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $event): string => $event->value, self::cases());
    }
}
