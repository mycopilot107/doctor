<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Raised when an action is not allowed by the clinic's plan (a feature the
 * plan lacks, or a usage limit that has been reached).
 *
 * Rendered as HTTP 402 JSON for the API, and as a redirect back with an
 * upgrade prompt for the web app.
 */
class PlanRestrictedException extends RuntimeException
{
    public const LIMIT_REACHED = 'plan_limit_reached';

    public const FEATURE_UNAVAILABLE = 'plan_feature_unavailable';

    public function __construct(
        string $message,
        public readonly string $reason,
        public readonly ?string $resource = null,
        public readonly ?int $limit = null,
        public readonly ?int $usage = null,
    ) {
        parent::__construct($message);
    }

    public static function limitReached(string $resource, string $label, int $limit, int $usage): self
    {
        return new self(
            "Your plan allows {$limit} {$label}. Upgrade your plan to add more.",
            self::LIMIT_REACHED,
            $resource,
            $limit,
            $usage,
        );
    }

    public static function featureUnavailable(string $feature, string $label): self
    {
        return new self(
            "{$label} is not included in your current plan. Upgrade your plan to use it.",
            self::FEATURE_UNAVAILABLE,
            $feature,
        );
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => $this->getMessage(),
                'code' => $this->reason,
                'resource' => $this->resource,
                'limit' => $this->limit,
                'usage' => $this->usage,
                'upgrade_required' => true,
            ], 402);
        }

        return back()
            ->withInput()
            ->withErrors(['plan' => $this->getMessage()])
            ->with('upgrade_prompt', true);
    }
}
