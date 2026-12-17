<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AcademicResource;
use App\Models\AcademicCourse;
use App\Models\Achievement;
use App\Models\ExamSchedule;
use App\Models\Student;
use App\Models\StudySession;
use App\Support\ApiError;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Academic monitoring.
 *
 * Students keep their own records: courses (academic progress), study sessions
 * (study hours), achievements and exam dates (reminders are sent before each
 * exam). The office can read any student's records and a summary of all
 * residents, but does not edit them.
 *
 * Routes: GET /api/academic            the student's records (office: ?student_id=)
 *         POST/PUT/DELETE /api/academic/{courses|study|achievements|exams}[/{id}]
 *         GET /api/academic/summary    the office's overview of all residents
 */
class AcademicController extends Controller
{
    public const TYPES = ['courses', 'study', 'achievements', 'exams'];

    private const MODELS = [
        'courses' => AcademicCourse::class, 'study' => StudySession::class,
        'achievements' => Achievement::class, 'exams' => ExamSchedule::class,
    ];

    /** Every record of one student, each tagged with its type. */
    public function index(Request $request): JsonResponse
    {
        if ($this->isAdmin($request)) {
            $request->validate(['student_id' => ['required', 'integer', 'exists:students,id']]);
            $student = Student::query()->findOrFail($request->integer('student_id'));
        } else {
            $student = $this->student($request);
        }

        $records = collect()
            ->concat($student->courses()->get())
            ->concat($student->studySessions()->with('course')->get())
            ->concat($student->achievements()->get())
            ->concat($student->exams()->with('course')->orderBy('exam_date')->get());

        return response()->json([
            'data' => AcademicResource::collection($records),
            'study_goal' => $student->study_goal,
        ]);
    }

    public function store(Request $request, string $type): JsonResponse
    {
        $me = $this->student($request);
        $data = $this->validated($request, $type, $me);
        $record = self::MODELS[$type]::create($data + ['student_id' => $me->id]);
        $this->remindSoon($type);

        return $this->saved(new AcademicResource($record->fresh()->loadMissing($this->relations($type))), 'Saved.', 201);
    }

    public function update(Request $request, string $type, int $id): JsonResponse
    {
        $me = $this->student($request);
        $record = $this->find($type, $id, $me);
        $data = $this->validated($request, $type, $me, $record);
        if ($type === 'exams' && ($data['exam_date'] ?? null) !== $record->exam_date?->toDateString()) {
            // A new date deserves a new reminder.
            $data['reminder_sent_at'] = null;
        }
        $record->update($data);
        $this->remindSoon($type);

        return $this->saved(new AcademicResource($record->fresh()->loadMissing($this->relations($type))), 'Saved.');
    }

    /** An exam saved inside the reminder window gets its reminder at once, not at the next hourly check. */
    private function remindSoon(string $type): void
    {
        if ($type === 'exams') {
            app(\App\Services\ExamReminders::class)->sendDue();
        }
    }

    public function destroy(Request $request, string $type, int $id): JsonResponse
    {
        $this->find($type, $id, $this->student($request))->delete();

        return $this->done('Deleted.');
    }

    /** Office: each resident's study hours this week, goal, courses and next exam. */
    public function summary(): JsonResponse
    {
        $week = now()->subDays(6)->toDateString();
        $today = now()->toDateString();
        $students = Student::query()->active()->with('user')
            ->withSum(['studySessions as week_hours' => fn ($q) => $q->where('date', '>=', $week)], 'hours')
            ->withCount(['courses as active_courses' => fn ($q) => $q->where('status', 'active')])
            ->withCount('achievements')
            ->withMin(['exams as next_exam' => fn ($q) => $q->where('exam_date', '>=', $today)], 'exam_date')
            ->get();

        return response()->json(['data' => $students->map(fn (Student $s) => [
            'student_id' => $s->id,
            'week_hours' => (float) $s->week_hours,
            'study_goal' => $s->study_goal,
            'active_courses' => (int) $s->active_courses,
            'achievements' => (int) $s->achievements_count,
            'next_exam' => $s->next_exam ? substr((string) $s->next_exam, 0, 10) : null,
        ])->values()]);
    }

    private function validated(Request $request, string $type, Student $me, ?Model $record = null): array
    {
        $today = now()->toDateString();
        $courseRule = Rule::exists('academic_courses', 'id')->where('student_id', $me->id);

        if ($type === 'courses') {
            $request->merge(['code' => preg_replace('/^([A-Z]+)(\d)/', '$1 $2', preg_replace('/\s+/', ' ', strtoupper(trim((string) $request->input('code')))))]);

            return $request->validate([
                'code' => ['required', 'regex:/^[A-Z]{2,4} \d{3}$/', Rule::unique('academic_courses', 'code')->where('student_id', $me->id)->ignore($record?->id)],
                'title' => ['required', 'string', 'min:3', 'max:120'],
                'credits' => ['required', 'integer', 'between:1,6'],
                'status' => ['required', Rule::in(['active', 'completed'])],
            ], ['code.regex' => 'Use letters, a space and three digits, for example CSC 400.', 'code.unique' => 'You already have this course.']);
        }
        if ($type === 'study') {
            $data = $request->validate([
                'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today, 'after_or_equal:'.now()->subDays(365)->toDateString()],
                'hours' => ['required', 'numeric', 'min:0.5', 'max:12', 'multiple_of:0.5'],
                'course_id' => ['nullable', 'integer', $courseRule],
                'note' => ['nullable', 'string', 'max:120'],
            ]);
            $sameDay = StudySession::query()->where('student_id', $me->id)->whereDate('date', $data['date'])
                ->when($record, fn ($q) => $q->where('id', '!=', $record->id))->sum('hours');
            if ($sameDay + $data['hours'] > 16) {
                throw ApiError::make('sprog.errDayTotal', ['n' => 16 - $sameDay], 'At most 16 hours of study a day.', 'hours');
            }

            return $data;
        }
        if ($type === 'achievements') {
            return $request->validate([
                'title' => ['required', 'string', 'min:3', 'max:120'],
                'category' => ['required', Rule::in(config('dorm.achievement_categories'))],
                'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            ]);
        }

        return $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:120'],
            'course_id' => ['nullable', 'integer', $courseRule],
            'exam_date' => ['required', 'date_format:Y-m-d', $record ? 'nullable' : 'after_or_equal:'.$today],
            'start_time' => ['nullable', 'date_format:H:i'],
            'location' => ['nullable', 'string', 'max:120'],
        ]);
    }

    private function find(string $type, int $id, Student $me): Model
    {
        $record = self::MODELS[$type]::query()->where('student_id', $me->id)->find($id);
        if (! $record) {
            throw new ApiError('notFound', [], 'This record does not exist.', 404);
        }

        return $record;
    }

    private function relations(string $type): array
    {
        return in_array($type, ['study', 'exams'], true) ? ['course'] : [];
    }
}
