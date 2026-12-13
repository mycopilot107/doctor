<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Clinic\StorePrescriptionHeaderRequest;

/**
 * API create-prescription payload. Same rules as the web form: the treating
 * doctor supplies every clinical field; `action=finalize` also needs
 * `doctor_confirms_content`.
 */
class StorePrescriptionRequest extends StorePrescriptionHeaderRequest {}
