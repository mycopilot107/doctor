<?php

namespace App\Http\Requests\Clinic;

/**
 * Same rules as creating a holiday (the date stays unique per clinic).
 */
class UpdateClinicHolidayRequest extends StoreClinicHolidayRequest {}
