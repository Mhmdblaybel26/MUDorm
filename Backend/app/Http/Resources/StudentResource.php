<?php

namespace App\Http\Resources;

use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A student, in the shape the frontend has always used (students collection).
 *
 * The temporary password is included only for administrators, and only while the
 * student has not chosen their own (the office passes it on to the student).
 */
class StudentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $s = $this->resource;
        $user = $s->user;
        $viewer = $request->user();
        $isAdmin = $viewer?->isAdmin();

        return [
            'id' => $s->id,
            'user_id' => $s->user_id,
            'name' => $user?->name,
            'name_ar' => $user?->name_ar,
            'email' => $user?->email,
            'university_id' => $s->university_id,
            'phone' => $s->phone,
            'gender' => $s->gender,
            'major' => $s->major,
            'year' => $s->year,
            'status' => $user?->status,
            'note' => (string) $user?->status_note,
            'registered_at' => Fmt::dt($s->created_at),
            'must_change_password' => (bool) $user?->must_change_password,
            'password' => $isAdmin && $user?->must_change_password ? $user->temp_password : null,
            'avatar' => $user?->avatarUrl(),
            'study_goal' => $s->study_goal,
            'announcements_seen_at' => Fmt::dt($s->announcements_seen_at),
            'last_login_at' => $isAdmin ? Fmt::dt($user?->last_login_at) : null,
        ];
    }
}
