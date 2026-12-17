<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Hours studied on a day, for one of the student's courses or general study (no course). */
class StudySession extends Model
{
    protected $fillable = ['student_id', 'course_id', 'date', 'hours', 'note'];

    protected function casts(): array
    {
        return ['date' => 'date', 'hours' => 'float'];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(AcademicCourse::class, 'course_id');
    }
}
