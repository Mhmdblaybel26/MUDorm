<?php

namespace App\Http\Resources;

use App\Models\AcademicCourse;
use App\Models\Achievement;
use App\Models\ExamSchedule;
use App\Models\StudySession;
use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Courses, study sessions, achievements and exams, each tagged with its `type`
 * (course, study, achievement, exam) as the progress page expects.
 * General study (no course) is shown with the course code "GEN".
 */
class AcademicResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return match (true) {
            $r instanceof AcademicCourse => [
                'id' => $r->id, 'type' => 'course', 'student_id' => $r->student_id, 'code' => $r->code, 'title' => $r->title,
                'credits' => $r->credits, 'status' => $r->status, 'date' => Fmt::date($r->created_at),
            ],
            $r instanceof StudySession => [
                'id' => $r->id, 'type' => 'study', 'student_id' => $r->student_id, 'date' => Fmt::date($r->date),
                'hours' => (float) $r->hours, 'course_id' => $r->course_id, 'course' => $r->course?->code ?? 'GEN', 'note' => (string) $r->note,
            ],
            $r instanceof Achievement => [
                'id' => $r->id, 'type' => 'achievement', 'student_id' => $r->student_id, 'title' => $r->title,
                'category' => $r->category, 'date' => Fmt::date($r->date),
            ],
            $r instanceof ExamSchedule => [
                'id' => $r->id, 'type' => 'exam', 'student_id' => $r->student_id, 'title' => $r->title,
                'course_id' => $r->course_id, 'course' => $r->course?->code, 'date' => Fmt::date($r->exam_date),
                'time' => Fmt::time($r->start_time), 'location' => (string) $r->location,
                'reminded' => $r->reminder_sent_at !== null,
            ],
        };
    }
}
