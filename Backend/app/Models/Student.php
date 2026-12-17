<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A resident's profile (one per student account). Name, e-mail, password and
 * account status are on the linked user.
 */
class Student extends Model
{
    use SoftDeletes;

    protected $fillable = ['user_id', 'university_id', 'gender', 'major', 'year', 'phone', 'study_goal', 'announcements_seen_at'];

    protected $with = ['user'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'study_goal' => 'integer',
            'announcements_seen_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(RoomAssignment::class);
    }

    public function activeAssignment(): HasOne
    {
        return $this->hasOne(RoomAssignment::class)->where('status', 'active');
    }

    public function medicalProfile(): HasOne
    {
        return $this->hasOne(MedicalProfile::class);
    }

    public function application(): HasOne
    {
        return $this->hasOne(HousingApplication::class)->latestOfMany();
    }

    public function courses(): HasMany
    {
        return $this->hasMany(AcademicCourse::class);
    }

    public function studySessions(): HasMany
    {
        return $this->hasMany(StudySession::class);
    }

    public function achievements(): HasMany
    {
        return $this->hasMany(Achievement::class);
    }

    public function exams(): HasMany
    {
        return $this->hasMany(ExamSchedule::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereHas('user', fn ($q) => $q->where('status', 'active'));
    }

    public function isActive(): bool
    {
        return $this->user?->status === 'active';
    }

    public function room(): ?Room
    {
        return $this->activeAssignment?->room;
    }

    /** The medical profile, created empty the first time it is needed. */
    public function profile(): MedicalProfile
    {
        return $this->medicalProfile ?? $this->medicalProfile()->create([]);
    }
}
