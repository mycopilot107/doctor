<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Clinic\UpdateAppointmentStatusRequest as ClinicUpdateAppointmentStatusRequest;

/**
 * Accepts the canonical statuses (scheduled, checked_in, in_consult,
 * completed, cancelled) plus the friendly aliases `arrived` and `start`.
 */
class UpdateAppointmentStatusRequest extends ClinicUpdateAppointmentStatusRequest
{
    private const ALIASES = [
        'arrived' => 'checked_in',
        'start' => 'in_consult',
    ];

    protected function prepareForValidation(): void
    {
        $status = $this->input('status');

        if (is_string($status) && isset(self::ALIASES[$status])) {
            $this->merge(['status' => self::ALIASES[$status]]);
        }
    }
}
