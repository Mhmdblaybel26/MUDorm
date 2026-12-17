<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Blood type, allergies and emergency contact. The student reads it; only the office edits it. */
class MedicalProfile extends Model
{
    protected $fillable = [
        'student_id', 'blood_type', 'allergies', 'conditions', 'medications', 'emergency_name', 'emergency_relation', 'emergency_phone',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
