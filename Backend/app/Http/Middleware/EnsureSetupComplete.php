<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The administrator's mandatory first-login setup.
 *
 * Until the administrator has entered a full name, a personal username and a new
 * password (POST /api/auth/setup), every console endpoint answers 403 with code
 * "setupRequired". The popup in the console is only the visible side of this
 * rule: closing it or calling the API directly does not get past it.
 */
class EnsureSetupComplete
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->needsSetup()) {
            return response()->json([
                'message' => 'Complete the first-login setup before using the console.',
                'code' => 'setupRequired',
            ], 403);
        }

        return $next($request);
    }
}
