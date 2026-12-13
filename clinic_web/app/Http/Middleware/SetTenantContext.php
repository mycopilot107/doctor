<?php

namespace App\Http\Middleware;

use App\Models\Clinic;
use App\Models\User;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetTenantContext
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        $this->tenant->clear();

        if ($user === null) {
            return $next($request);
        }

        $clinicId = null;

        if ($user->clinic_id !== null) {
            $clinicId = (int) $user->clinic_id;
        } elseif ($user->isSuperAdmin()) {
            $clinicId = $this->superAdminClinicId($request);
        }

        $this->tenant->set($clinicId, $user);

        return $next($request);
    }

    private function superAdminClinicId(Request $request): ?int
    {
        // API: explicit header.
        if ($this->isApiRequest($request)) {
            $header = $request->header('X-Clinic-Id');

            if ($header !== null && ctype_digit((string) $header)) {
                return Clinic::whereKey((int) $header)->exists() ? (int) $header : null;
            }

            return null;
        }

        // Web: impersonation stored in session.
        if ($request->hasSession()) {
            $impersonated = $request->session()->get('impersonated_clinic_id');

            if ($impersonated !== null) {
                return (int) $impersonated;
            }
        }

        return null;
    }

    private function isApiRequest(Request $request): bool
    {
        return $request->is('api/*');
    }
}
