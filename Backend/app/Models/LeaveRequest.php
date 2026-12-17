<?php

namespace App\Models;

use App\Models\Concerns\HasReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * temporary: permission to leave or come back outside the gate hours, or nights away;
 * final:     the student leaves the dormitory for good (approval ends the stay).
 */
class LeaveRequest extends Model
{
    use HasReference;

    protected $fillable = [
        'student_id', 'type', 'departure_date', 'departure_time', 'return_date', 'return_time', 'destination',
        'reason', 'status', 'note', 'decided_at', 'decided_by',
    ];

    protected function casts(): array
    {
        return ['departure_date' => 'date', 'return_date' => 'date', 'decided_at' => 'datetime'];
    }

    public function referencePrefix(): string
    {
        return 'LV-';
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
