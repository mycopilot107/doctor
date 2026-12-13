<?php

namespace App\Enums;

/**
 * Capabilities a subscription plan can include. Patient management and
 * appointments are part of every plan and are not listed here.
 */
enum PlanFeature: string
{
    case Prescriptions = 'prescriptions';
    case StaffManagement = 'staff_management';
    case WhatsAppReminders = 'whatsapp_reminders';
    case Billing = 'billing';
    case Reports = 'reports';
    case AdvancedReports = 'advanced_reports';
    case AdvancedClinicFeatures = 'advanced_clinic_features';

    public function label(): string
    {
        return match ($this) {
            self::Prescriptions => 'Digital prescriptions',
            self::StaffManagement => 'Staff management',
            self::WhatsAppReminders => 'WhatsApp reminders',
            self::Billing => 'Billing & invoices',
            self::Reports => 'Reports',
            self::AdvancedReports => 'Advanced reports',
            self::AdvancedClinicFeatures => 'Advanced clinic features',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Prescriptions => 'Write, finalise and share prescriptions',
            self::StaffManagement => 'Add receptionists and clinic assistants',
            self::WhatsAppReminders => 'Appointment, follow-up and receipt messages on WhatsApp',
            self::Billing => 'Patient invoices, payments and receipts',
            self::Reports => 'Daily revenue, payment methods and visit summaries',
            self::AdvancedReports => 'Monthly trends and doctor-wise revenue',
            self::AdvancedClinicFeatures => 'Patient document storage, clinic holidays and doctor leave planning',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $feature): string => $feature->value, self::cases());
    }
}
