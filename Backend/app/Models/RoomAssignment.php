<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student's stay in a room for one semester. At most one is active per student. */
class RoomAssignment extends Model
{
    protected $fillable = [
        'student_id', 'room_id', 'start_date', 'end_date', 'status', 'academic_year', 'semester', 'ended_at', 'assigned_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'ended_at' => 'datetime',
            'academic_year' => 'integer',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
