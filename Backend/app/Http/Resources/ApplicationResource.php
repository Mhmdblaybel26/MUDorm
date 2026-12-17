<?php

namespace App\Http\Resources;

use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $a = $this->resource;

        return array_merge($a->only([
            'id', 'ref', 'status', 'first_name_en', 'first_name_ar', 'father_name_en', 'father_name_ar', 'last_name_en',
            'last_name_ar', 'full_name', 'full_name_ar', 'mother_name_en', 'mother_name_ar', 'place_of_birth', 'nationality',
            'gender', 'guardian_name', 'guardian_relation', 'guardian_phone', 'university_id', 'email', 'phone', 'governorate',
            'home_town', 'address', 'major', 'year', 'room_type', 'reason', 'blood_type', 'medical_notes', 'academic_year',
            'semester', 'decision_note', 'student_id',
        ]), [
            'date_of_birth' => Fmt::date($a->date_of_birth),
            'extra' => $a->extra ?? [],
            'submitted_at' => Fmt::dt($a->submitted_at),
            'decided_at' => Fmt::dt($a->decided_at),
            'decision_note' => (string) $a->decision_note,
            // The meeting at the dorm office chosen at acceptance (Y-m-d and H:i), or null.
            'meeting_date' => Fmt::date($a->meeting_date),
            'meeting_time' => $a->meeting_time ? substr((string) $a->meeting_time, 0, 5) : null,
        ]);
    }
}
