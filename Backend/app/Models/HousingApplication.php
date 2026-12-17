<?php

namespace App\Models;

use App\Models\Concerns\HasReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A housing application sent from the public homepage. */
class HousingApplication extends Model
{
    use HasReference, SoftDeletes;

    protected $fillable = [
        'status', 'first_name_en', 'first_name_ar', 'father_name_en', 'father_name_ar', 'last_name_en', 'last_name_ar',
        'full_name', 'full_name_ar', 'mother_name_en', 'mother_name_ar', 'date_of_birth', 'place_of_birth', 'nationality',
        'gender', 'guardian_name', 'guardian_relation', 'guardian_phone', 'university_id', 'email', 'phone', 'governorate',
        'home_town', 'address', 'major', 'year', 'room_type', 'reason', 'blood_type', 'medical_notes', 'academic_year',
        'semester', 'extra', 'submitted_at', 'decided_at', 'decision_note', 'reviewed_by', 'student_id',
        // Chosen by the office when it accepts: when the new resident comes to the dorm office.
        'meeting_date', 'meeting_time',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'extra' => 'array',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'meeting_date' => 'date',
            'year' => 'integer',
            'academic_year' => 'integer',
        ];
    }

    public function referencePrefix(): string
    {
        return 'APP-'.$this->academic_year.'-';
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
