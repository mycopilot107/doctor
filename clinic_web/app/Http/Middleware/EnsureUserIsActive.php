<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * End the web session of a user who was deactivated after logging in.
     * API tokens are revoked on deactivation, so only sessions need this.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = Auth::guard('web')->user();

        if ($user !== null && ! $user->is_active) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                abort(401, 'This account has been deactivated.');
            }

            return redirect()->route('login')->withErrors([
                'login' => 'This account has been deactivated. Please contact your administrator.',
            ]);
        }

        return $next($request);
    }
}
