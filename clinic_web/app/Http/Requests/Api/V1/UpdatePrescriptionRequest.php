<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Clinic\UpdatePrescriptionRequest as ClinicUpdatePrescriptionRequest;

/**
 * API draft-update payload (draft prescriptions of the treating doctor only).
 */
class UpdatePrescriptionRequest extends ClinicUpdatePrescriptionRequest {}
