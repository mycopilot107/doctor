<?php

namespace App\Enums;

enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case ClinicOwner = 'clinic_owner';
    case Doctor = 'doctor';
    case Receptionist = 'receptionist';
    case ClinicAssistant = 'clinic_assistant';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::ClinicOwner => 'Clinic Owner',
            self::Doctor => 'Doctor',
            self::Receptionist => 'Receptionist',
            self::ClinicAssistant => 'Clinic Assistant',
        };
    }

    public function isClinicRole(): bool
    {
        return $this !== self::SuperAdmin;
    }

    /**
     * @return array<int, self>
     */
    public static function clinicRoles(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $role): bool => $role->isClinicRole(),
        ));
    }
}
