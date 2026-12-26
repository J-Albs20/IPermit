<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    /**
     * Restrict a route to one or more user roles.
     *
     * Usage: ->middleware('role:admin,cho_staff')
     *
     * Must run after auth:sanctum. Returns 403 (not a redirect) since this
     * is an API-only middleware stack.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role, $roles, true)) {
            return response()->json([
                'message' => 'You do not have permission to perform this action.',
            ], 403);
        }

        if (($user->is_active ?? true) === false) {   // only an account the administrator disabled
            return response()->json(['message' => 'This account is disabled. Ask the administrator.'], 403);
        }

        // A temporary password (set by the administrator) must be replaced first: only these three requests are allowed until then.
        if (($user->must_change_password ?? false) && ! $request->is('api/me', 'api/logout', 'api/account/password')) {
            return response()->json(['message' => 'Choose a new password first.', 'code' => 'password_change_required'], 403);
        }

        return $next($request);
    }
}
