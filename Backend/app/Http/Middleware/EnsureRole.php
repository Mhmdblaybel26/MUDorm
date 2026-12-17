<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * role:admin, role:student or role:admin,student — the signed-in user must have
 * one of these roles. Students can never reach administrative endpoints.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (! $user || ! in_array($user->role?->slug, $roles, true)) {
            return response()->json(['message' => 'You do not have access to this part of MU Dorm.', 'code' => 'forbidden'], 403);
        }

        return $next($request);
    }
}
