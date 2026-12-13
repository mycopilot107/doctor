<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Clinic\FinalizePrescriptionRequest as ClinicFinalizePrescriptionRequest;

/**
 * Requires `doctor_confirms_content: true` and finalize rights on the draft.
 */
class FinalizePrescriptionRequest extends ClinicFinalizePrescriptionRequest {}
