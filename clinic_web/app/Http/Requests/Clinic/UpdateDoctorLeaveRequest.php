<?php

namespace App\Http\Requests\Clinic;

/**
 * Same rules as creating a leave; authorization is checked against the
 * leave's doctor in the controller.
 */
class UpdateDoctorLeaveRequest extends StoreDoctorLeaveRequest {}
