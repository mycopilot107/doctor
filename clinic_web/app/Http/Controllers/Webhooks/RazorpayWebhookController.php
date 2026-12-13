<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Subscription\RazorpayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class RazorpayWebhookController extends Controller
{
    public function __invoke(Request $request, RazorpayService $razorpay): JsonResponse
    {
        try {
            $result = $razorpay->handleWebhook(
                $request->getContent(),
                $request->header('X-Razorpay-Signature'),
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }

        return response()->json(['status' => 'ok', ...$result]);
    }
}
