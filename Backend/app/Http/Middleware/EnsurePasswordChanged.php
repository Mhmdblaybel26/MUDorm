<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A student signed in with the temporary password the office gave them can only
 * choose a new password (POST /api/auth/password); the portal stays closed until then.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->isStudent() && $user->must_change_password) {
            return response()->json([
                'message' => 'Choose a new password before using the portal.',
                'code' => 'passwordChangeRequired',
            ], 403);
        }

        return $next($request);
    }
}
