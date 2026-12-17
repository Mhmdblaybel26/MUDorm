<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcademicCourse extends Model
{
    protected $fillable = ['student_id', 'code', 'title', 'credits', 'status'];

    protected function casts(): array
    {
        return ['credits' => 'integer'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
