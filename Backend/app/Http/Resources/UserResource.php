<?php

namespace App\Http\Resources;

use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The signed-in account (GET /api/auth/me). Students also get their profile. */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this->resource;
        $base = [
            'id' => $user->id,
            'role' => $user->role?->slug,
            'username' => $user->username,
            'name' => $user->name,
            'name_ar' => $user->name_ar,
            'email' => $user->email,
            'avatar' => $user->avatarUrl(),
            'status' => $user->status,
            'must_change_password' => (bool) $user->must_change_password,
            'setup_required' => $user->needsSetup(),
            'notifications_seen_at' => Fmt::dt($user->notifications_seen_at),
        ];
        if ($user->isStudent() && $user->student) {
            $base['student'] = new StudentResource($user->student);
        }

        return $base;
    }
}
