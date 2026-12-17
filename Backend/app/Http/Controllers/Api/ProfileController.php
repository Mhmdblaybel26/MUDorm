<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\StudentResource;
use App\Http\Resources\UserResource;
use App\Support\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The signed-in user's own profile.
 * - Everyone: profile photo.
 * - Administrator: name (shown throughout the system), username, e-mail.
 * - Student: weekly study goal and "announcements seen". Students cannot change
 *   their name, university ID or contact details (the office does).
 */
class ProfileController extends Controller
{
    public function avatar(Request $request): JsonResponse
    {
        $request->validate(['avatar' => ['required', 'image', 'mimes:jpeg,png,webp,gif', 'max:'.config('dorm.max_upload_kb')]]);
        $user = $request->user();
        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }
        $user->forceFill(['avatar_path' => $this->storeImage($request->file('avatar'), 'avatars')])->save();

        return response()->json(['message' => 'Photo saved.', 'user' => new UserResource($user->fresh()->load('student'))]);
    }

    public function removeAvatar(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }
        $user->forceFill(['avatar_path' => null])->save();

        return response()->json(['message' => 'Photo removed.', 'user' => new UserResource($user->fresh()->load('student'))]);
    }

    public function updateAdmin(Request $request): JsonResponse
    {
        $user = $request->user();
        $request->merge(['username' => Str::lower(trim((string) $request->input('username', $user->username)))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'name_ar' => ['nullable', 'string', 'max:120'],
            'username' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[a-z][a-z0-9._-]*$/', Rule::unique('users', 'username')->ignore($user->id)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);
        $user->forceFill([
            'name' => trim($data['name']), 'name_ar' => $data['name_ar'] ?? null,
            'username' => $data['username'], 'email' => isset($data['email']) ? Str::lower($data['email']) : null,
        ])->save();

        return response()->json(['message' => 'Profile saved.', 'user' => new UserResource($user->fresh())]);
    }

    /** The student's signed dorm pass (code and QR content). */
    public function pass(Request $request, \App\Services\PassCode $pass): JsonResponse
    {
        $student = $this->student($request);

        return response()->json(['data' => ['code' => $pass->code($student), 'payload' => $pass->payload($student)]]);
    }

    public function updateStudent(Request $request): JsonResponse
    {
        $student = $this->student($request);
        $data = $request->validate([
            'study_goal' => ['sometimes', 'integer', 'between:1,60'],
            'announcements_seen' => ['sometimes', 'accepted'],
        ]);
        if (! $data) {
            throw ApiError::make('nothingToSave', [], 'Nothing to save.');
        }
        if (isset($data['study_goal'])) {
            $student->study_goal = $data['study_goal'];
        }
        if (isset($data['announcements_seen'])) {
            $student->announcements_seen_at = now();
        }
        $student->save();

        return $this->saved(new StudentResource($student->fresh()), 'Saved.');
    }
}
