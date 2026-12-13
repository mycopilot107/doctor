<?php

namespace App\Http\Requests\Clinic;

/**
 * Same rules as registration; the UHID is never editable.
 */
class UpdatePatientRequest extends StorePatientRequest {}
