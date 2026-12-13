<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreClientErrorRequest;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class ClientErrorController extends Controller
{
    /**
     * Log a mobile app crash so it shows up next to server errors (and in
     * Slack when configured). Works before login; the user is attached when
     * a valid token is sent.
     */
    public function __invoke(StoreClientErrorRequest $request): Response
    {
        $user = auth('sanctum')->user();

        Log::log($request->boolean('fatal') ? 'error' : 'warning', 'Mobile app error: '.$request->validated('message'), [
            'source' => 'mobile',
            'user_id' => $user?->getKey(),
            'clinic_id' => $user?->clinic_id,
            ...$request->safe()->except('message'),
        ]);

        return response()->noContent(202);
    }
}
