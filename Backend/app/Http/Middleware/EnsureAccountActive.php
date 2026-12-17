<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A disabled (or archived) account loses access at once, even with a token that
 * was issued before it was disabled: the token is revoked and 401 is returned.
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && (! $user->isActive() || $user->trashed())) {
            $user->currentAccessToken()?->delete();

            return response()->json([
                'message' => 'This account is disabled.',
                'code' => 'accountDisabled',
                'params' => ['note' => (string) $user->status_note],
            ], 401);
        }

        return $next($request);
    }
}
