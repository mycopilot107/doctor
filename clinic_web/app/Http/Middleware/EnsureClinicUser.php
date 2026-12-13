<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureClinicUser
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null || ! $user->role->isClinicRole() || $user->clinic_id === null) {
            abort(403, 'This area is restricted to clinic users.');
        }

        return $next($request);
    }
}
