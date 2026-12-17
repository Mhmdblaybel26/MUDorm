<?php

namespace App\Models;

use App\Models\Concerns\HasReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student asks to see the on-site doctor. */
class HealthRequest extends Model
{
    use HasReference;

    protected $fillable = ['student_id', 'urgency', 'symptoms', 'status', 'appointment_at', 'note'];

    protected function casts(): array
    {
        return ['appointment_at' => 'datetime'];
    }

    public function referencePrefix(): string
    {
        return 'HR-';
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
