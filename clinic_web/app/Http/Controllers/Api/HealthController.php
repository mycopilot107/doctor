<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\HealthCheckService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HealthController extends Controller
{
    /**
     * Detailed health for uptime monitors. Hidden (404) without the token so
     * infrastructure details are never public.
     */
    public function __invoke(Request $request, HealthCheckService $health): JsonResponse
    {
        $expected = (string) config('monitoring.token');
        $given = (string) ($request->header('X-Health-Token') ?? $request->query('token', ''));

        abort_if($expected === '' || ! hash_equals($expected, $given), 404);

        $checks = $health->run();
        $healthy = $health->isHealthy($checks);

        return response()->json([
            'status' => $healthy ? 'ok' : 'fail',
            'checked_at' => now()->toIso8601String(),
            'release' => is_file(base_path('RELEASE')) ? trim((string) file_get_contents(base_path('RELEASE'))) : null,
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }
}
