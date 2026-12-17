<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AcademicResource;
use App\Http\Resources\ApplicationResource;
use App\Http\Resources\AssignmentResource;
use App\Http\Resources\MedicalProfileResource;
use App\Http\Resources\ResidentResource;
use App\Http\Resources\StudentResource;
use App\Models\RoomSwapRequest;
use App\Models\Student;
use App\Services\AccountService;
use App\Services\Activity;
use App\Services\Formatting;
use App\Services\Notifier;
use App\Support\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Student Management (administrator). Students cannot create accounts: only
 * the office does, here or from an accepted housing application.
 *
 * Students may call GET /api/students too: they receive the residents they may
 * know about (name, photo and room only, see ResidentResource), for roommates
 * and room swaps.
 */
class StudentController extends Controller
{
    public function __construct(private AccountService $accounts) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        if (! $this->isAdmin($request)) {
            // Residents of the student's own wings (female and male wings are separate):
            // possible roommates and room-swap partners, plus anyone in the student's swap history.
            $me = $this->student($request);
            $swapIds = RoomSwapRequest::query()->where('requester_id', $me->id)->orWhere('target_id', $me->id)
                ->get(['requester_id', 'target_id'])->flatMap(fn ($w) => [$w->requester_id, $w->target_id])->unique();
            $residents = Student::query()->withTrashed()
                ->where(fn ($q) => $q->where('id', $me->id)->orWhereIn('id', $swapIds)
                    ->orWhere(fn ($r) => $r->where('gender', $me->gender)->whereHas('activeAssignment')->active()))
                ->with('user')->orderBy('id');

            return $this->paginate($residents, ResidentResource::class, $request);
        }

        $query = Student::query()->with('user')
            ->when($request->filled('status'), fn ($q) => $q->whereHas('user', fn ($u) => $u->where('status', $request->input('status'))))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->input('q').'%';
                $q->where(fn ($w) => $w->where('university_id', 'like', $term)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('name_ar', 'like', $term)->orWhere('email', 'like', $term)));
            })
            ->orderByDesc('created_at');

        return $this->paginate($query, StudentResource::class, $request);
    }

    /** A complete profile: account, stays, application, health profile and academic summary. */
    public function show(Student $student): JsonResponse
    {
        $student->load(['assignments', 'application', 'medicalProfile', 'courses', 'achievements', 'exams.course', 'studySessions.course']);
        $week = now()->subDays(6)->toDateString();

        return response()->json(['data' => [
            'student' => new StudentResource($student),
            'assignments' => AssignmentResource::collection($student->assignments),
            'application' => $student->application ? new ApplicationResource($student->application) : null,
            'medical' => new MedicalProfileResource($student->profile()),
            'academic' => [
                'week_hours' => (float) $student->studySessions->where('date', '>=', $week)->sum('hours'),
                'study_goal' => $student->study_goal,
                'courses' => AcademicResource::collection($student->courses),
                'achievements' => AcademicResource::collection($student->achievements),
                'exams' => AcademicResource::collection($student->exams->sortBy('exam_date')->values()),
            ],
        ]]);
    }

    /** Creates a student account by hand. The response holds the sign-in details to pass on. */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $result = $this->accounts->create($data);

        return response()->json([
            'message' => 'Student account created.',
            'data' => new StudentResource($result['student']),
            'credentials' => ['username' => $result['student']->university_id, 'password' => $result['password']],
        ], 201);
    }

    public function update(Request $request, Student $student): JsonResponse
    {
        $data = $this->validated($request, $student);
        $user = $student->user;
        $idChanged = $student->university_id !== $data['university_id'];

        DB::transaction(function () use ($student, $user, $data) {
            $user->forceFill([
                'name' => $data['name'],
                'name_ar' => $data['name_ar'] ?? null,
                // The username follows the university ID.
                'username' => $data['university_id'],
                'email' => $data['email'],
            ])->save();
            $student->update([
                'university_id' => $data['university_id'], 'phone' => $data['phone'], 'gender' => $data['gender'],
                'major' => $data['major'], 'year' => (int) $data['year'],
            ]);
            $student->profile()->update(collect($data)->only([
                'blood_type', 'allergies', 'conditions', 'medications', 'emergency_name', 'emergency_relation', 'emergency_phone',
            ])->map(fn ($v) => (string) $v)->all());
        });

        $fresh = $student->fresh();
        Activity::log('student_updated', ['name' => Formatting::names($fresh)]);
        Notifier::student($fresh, 'profile_updated');

        return response()->json([
            'message' => 'Student updated.',
            'data' => new StudentResource($fresh),
            'medical' => new MedicalProfileResource($fresh->profile()),
            'id_changed' => $idChanged,
        ]);
    }

    /** Disables (with a note shown at sign-in) or enables an account. */
    public function status(Request $request, Student $student): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'disabled'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        if ($data['status'] === 'disabled' && $student->activeAssignment) {
            throw ApiError::make('studentHasRoom', ['room' => $student->activeAssignment->room?->number], 'End the student\'s stay before disabling the account.');
        }
        $student->user->forceFill([
            'status' => $data['status'],
            'status_note' => $data['status'] === 'disabled' ? ($data['note'] ?? null) : null,
        ])->save();
        if ($data['status'] === 'disabled') {
            $student->user->tokens()->delete();
        }
        Activity::log($data['status'] === 'disabled' ? 'student_disabled' : 'student_enabled', ['name' => Formatting::names($student)]);

        return $this->saved(new StudentResource($student->fresh()), 'Account updated.');
    }

    public function resetPassword(Student $student): JsonResponse
    {
        if (! $student->isActive()) {
            throw ApiError::make('studentDisabled', [], 'Enable the account first.');
        }
        $password = $this->accounts->resetPassword($student);

        return response()->json([
            'message' => 'A new temporary password was issued.',
            'data' => new StudentResource($student->fresh()),
            'credentials' => ['username' => $student->university_id, 'password' => $password],
        ]);
    }

    private function validated(Request $request, ?Student $student = null): array
    {
        $userId = $student?->user_id;
        $request->merge(['email' => AccountService::normalEmail($request->input('email'))]);

        return $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'name_ar' => ['nullable', 'string', 'max:120', 'regex:/\p{Arabic}/u'],
            'university_id' => [
                'required', 'regex:/^\d{8}$/',
                Rule::unique('students', 'university_id')->ignore($student?->id),
                Rule::unique('users', 'username')->ignore($userId),
            ],
            // The student's personal address (for example name@gmail.com): e-mails go there.
            'email' => ['required', 'string', 'max:120', 'email:rfc,strict', Rule::unique('users', 'email')->ignore($userId)],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9][0-9\s-]{6,18}$/'],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'major' => ['required', Rule::in(array_keys(config('dorm.majors')))],
            'year' => ['required', 'integer', 'between:1,5'],
            'password' => [$student ? 'prohibited' : 'nullable', 'string', \App\Support\Passwords::rule()],
            'blood_type' => ['nullable', Rule::in(array_merge([''], config('dorm.blood_types')))],
            'allergies' => ['nullable', 'string', 'max:255'],
            'conditions' => ['nullable', 'string', 'max:255'],
            'medications' => ['nullable', 'string', 'max:255'],
            'emergency_name' => ['nullable', 'string', 'min:3', 'max:120'],
            'emergency_relation' => ['nullable', Rule::in(config('dorm.relations'))],
            'emergency_phone' => ['nullable', 'string', 'regex:/^\+?[0-9][0-9\s-]{6,18}$/'],
        ], [
            'university_id.regex' => 'The university ID has 8 digits.',
            'university_id.unique' => 'Another student already has this university ID.',
            'email.unique' => 'Another account already uses this e-mail address.',
            'name_ar.regex' => 'Write the Arabic name in Arabic letters.',
        ]);
    }
}
