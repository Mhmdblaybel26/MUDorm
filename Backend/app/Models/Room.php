<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Room extends Model
{
    protected $fillable = ['number', 'wing', 'floor', 'type', 'capacity', 'status', 'photo_path', 'notes'];

    protected function casts(): array
    {
        return ['floor' => 'integer', 'capacity' => 'integer'];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(RoomAssignment::class);
    }

    public function activeAssignments(): HasMany
    {
        return $this->hasMany(RoomAssignment::class)->where('status', 'active');
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(RoomRating::class);
    }

    /** Maintenance, unavailable or uninhabitable: nobody can be placed here. */
    public function isClosed(): bool
    {
        return in_array($this->status, config('dorm.closed_room_states'), true);
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }
}
