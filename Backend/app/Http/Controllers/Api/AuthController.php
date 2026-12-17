<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Activity;
use App\Support\ApiError;
use App\Support\Passwords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Sign-in for both roles (one log-in page), sign-out, the signed-in account,
 * the administrator's mandatory first-login setup and password changes.
 *
 * Tokens are Laravel Sanctum personal access tokens, stored hashed in the
 * database, sent as "Authorization: Bearer <token>" and given an expiry:
 * DORM_TOKEN_HOURS for a normal sign-in, DORM_REMEMBER_DAYS with "Keep me signed in".
 */
class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'max:200'],
            'remember' => ['sometimes', 'boolean'],
        ]);
        $login = Str::lower(trim($data['username']));
        $key = 'login:'.sha1($login.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);
            throw new ApiError('tooManyAttempts', ['seconds' => $seconds], "Too many attempts. Try again in $seconds seconds.", 429);
        }

        $user = User::query()->where('username', $login)->orWhere('email', $login)->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, self::DECAY_SECONDS);
            throw new ApiError('badCredentials', [], 'The username or password is not correct.', 401);
        }
        RateLimiter::clear($key);

        if (! $user->isActive()) {
            throw new ApiError('accountDisabled', ['note' => (string) $user->status_note], 'This account is disabled.', 403);
        }

        $remember = (bool) ($data['remember'] ?? false);
        $expires = $remember ? now()->addDays(config('dorm.remember_days')) : now()->addHours(config('dorm.token_hours'));
        $token = $user->createToken($user->role->slug, [$user->role->slug], $expires);
        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $expires->format('Y-m-d\TH:i:s'),
            'user' => new UserResource($user->load('student')),
        ]);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('student'));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return $this->done('Signed out.');
    }

    /**
     * The administrator's first-login setup: full name, personal username and new
     * password. The initial credentials stop working at once (new username, new
     * password, every other token revoked).
     */
    public function setup(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->isAdmin()) {
            throw new ApiError('forbidden', [], 'Only the administrator has a first-login setup.', 403);
        }
        if (! $user->needsSetup()) {
            throw ApiError::make('setupDone', [], 'The first-login setup is already complete.');
        }

        $request->merge(['username' => Str::lower(trim((string) $request->input('username')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'name_ar' => ['nullable', 'string', 'max:120'],
            'username' => [
                'required', 'string', 'min:3', 'max:30', 'regex:/^[a-z][a-z0-9._-]*$/',
                Rule::notIn([$user->username]),
                Rule::unique('users', 'username')->ignore($user->id),
            ],
            'password' => ['required', 'string', 'confirmed', Passwords::rule()],
        ], [
            'username.regex' => 'Use lowercase letters, digits, dots, dashes or underscores, starting with a letter.',
            'username.not_in' => 'Choose a personal username, not the one given at installation.',
        ]);

        if (Hash::check($data['password'], $user->password)) {
            throw ApiError::make('samePassword', [], 'The new password must be different from the initial one.', 'password');
        }

        $user->forceFill([
            'name' => trim($data['name']),
            'name_ar' => isset($data['name_ar']) ? trim($data['name_ar']) : $user->name_ar,
            'username' => $data['username'],
            'password' => $data['password'],
            'must_change_password' => false,
            'setup_completed_at' => now(),
        ])->save();
        // Any other session opened with the initial credentials is closed.
        $current = $user->currentAccessToken();
        $user->tokens()->when($current, fn ($q) => $q->where('id', '!=', $current->id))->delete();
        Activity::log('admin_setup', ['name' => ['en' => $user->name, 'ar' => $user->name_ar ?: $user->name]]);

        return response()->json(['message' => 'Setup complete.', 'user' => new UserResource($user->fresh())]);
    }

    /**
     * Changes the signed-in user's password (students replacing a temporary one,
     * or anyone at any time from Settings). Other devices are signed out.
     */
    public function password(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'current' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', Passwords::rule()],
        ]);
        if (! Hash::check($data['current'], $user->password)) {
            throw ApiError::make('wrongCurrent', [], 'The current password is not correct.', 'current');
        }
        if (hash_equals($data['current'], $data['password'])) {
            throw ApiError::make('samePassword', [], 'Choose a password different from the current one.', 'password');
        }

        $user->forceFill(['password' => $data['password'], 'must_change_password' => false, 'temp_password' => null])->save();
        $current = $user->currentAccessToken();
        $user->tokens()->when($current, fn ($q) => $q->where('id', '!=', $current->id))->delete();

        return response()->json(['message' => 'Password changed.', 'user' => new UserResource($user->fresh()->load('student'))]);
    }
}
