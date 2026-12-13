<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDeviceTokenRequest;
use App\Services\Notification\DeviceTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceTokenController extends Controller
{
    public function store(StoreDeviceTokenRequest $request, DeviceTokenService $service): JsonResponse
    {
        $token = $service->register(
            $request->user(),
            $request->string('token')->toString(),
            $request->string('platform', 'android')->toString(),
            $request->input('device_name'),
        );

        return response()->json([
            'message' => 'Device token registered.',
            'data' => [
                'id' => $token->id,
                'platform' => $token->platform,
            ],
        ], 201);
    }

    public function destroy(Request $request, DeviceTokenService $service): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string', 'max:512'],
        ]);

        $service->unregister($request->user(), $request->string('token')->toString());

        return response()->json(['message' => 'Device token removed.']);
    }
}
