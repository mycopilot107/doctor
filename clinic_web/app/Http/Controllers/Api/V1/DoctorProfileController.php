<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateDoctorProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\Doctor;

class DoctorProfileController extends Controller
{
    /**
     * Doctor self-service: update the authenticated doctor's own profile.
     */
    public function update(UpdateDoctorProfileRequest $request): UserResource
    {
        $user = $request->user();

        $doctor = Doctor::query()->where('user_id', $user->id)->first();

        abort_if($doctor === null, 404, 'No doctor profile exists for this account.');

        $doctor->update($request->validated());

        return new UserResource($user->load('clinic'));
    }
}
