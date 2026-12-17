<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

/**
 * Everyone who can sign in: the dorm office (role admin) and the students.
 * A student's username is the university ID; the profile is in `students`.
 */
class User extends Authenticatable
{
    use HasApiTokens, Notifiable, SoftDeletes;

    protected $fillable = [
        'role_id', 'username', 'name', 'name_ar', 'email', 'password', 'must_change_password',
        'temp_password', 'setup_completed_at', 'status', 'status_note', 'avatar_path',
        'notifications_seen_at', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token', 'temp_password'];

    protected $with = ['role'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            // Reversible only with the app key; kept while the temporary password is in use.
            'temp_password' => 'encrypted',
            'must_change_password' => 'boolean',
            'setup_completed_at' => 'datetime',
            'notifications_seen_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    public function isAdmin(): bool
    {
        return $this->role?->slug === Role::ADMIN;
    }

    public function isStudent(): bool
    {
        return $this->role?->slug === Role::STUDENT;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** The administrator still has to complete the mandatory first-login setup. */
    public function needsSetup(): bool
    {
        return $this->isAdmin() && $this->setup_completed_at === null;
    }

    public function scopeAdmins(Builder $query): Builder
    {
        return $query->whereHas('role', fn ($q) => $q->where('slug', Role::ADMIN));
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? Storage::disk('public')->url($this->avatar_path) : null;
    }

    /** Where e-mail notifications go: the university address of the account. */
    public function routeNotificationForMail(): ?string
    {
        return $this->email;
    }
}
