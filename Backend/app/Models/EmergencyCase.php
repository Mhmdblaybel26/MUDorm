<?php

namespace App\Models;

use App\Models\Concerns\HasReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** An emergency the dorm office handles. Sensitive: only administrators can read it. */
class EmergencyCase extends Model
{
    use HasReference, SoftDeletes;

    protected $fillable = [
        'student_id', 'health_request_id', 'category', 'severity', 'title', 'description', 'action_taken',
        'status', 'occurred_at', 'resolved_at', 'reported_by',
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function referencePrefix(): string
    {
        return 'EMG-';
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function healthRequest(): BelongsTo
    {
        return $this->belongsTo(HealthRequest::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by')->withTrashed();
    }
}
