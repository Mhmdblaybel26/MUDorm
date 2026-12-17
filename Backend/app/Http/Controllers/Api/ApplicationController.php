<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApplicationResource;
use App\Http\Resources\StudentResource;
use App\Models\HousingApplication;
use App\Models\Student;
use App\Services\AccountService;
use App\Services\Activity;
use App\Services\ApplicationIntake;
use App\Services\Formatting;
use App\Services\Mailer;
use App\Support\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Housing applications: submitted from the public homepage, reviewed by the
 * administrator (accept or reject with a note), and turned into a student
 * account when accepted. Applicants are told the decision by e-mail.
 */
class ApplicationController extends Controller
{
    public function __construct(private AccountService $accounts) {}

    /** Public: the homepage's application form. */
    public function store(Request $request, ApplicationIntake $intake): JsonResponse
    {
        $application = $intake->submit($request->all());

        return response()->json([
            'message' => 'Application received.',
            'data' => ['ref' => $application->ref, 'email' => $application->email],
        ], 201);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = HousingApplication::query()->orderByDesc('submitted_at')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('academic_year'), fn ($q) => $q->where('academic_year', $request->integer('academic_year')))
            ->when($request->filled('semester'), fn ($q) => $q->where('semester', $request->input('semester')));

        return $this->paginate($query, ApplicationResource::class, $request);
    }

    public function show(HousingApplication $application): ApplicationResource
    {
        return new ApplicationResource($application);
    }

    /**
     * Accepts a pending application. The office gives the day and time it will meet
     * the new resident at the dorm office (meeting_date Y-m-d, meeting_time H:i).
     * Unless create_account is false, the student's account is created at once (or
     * linked, if the university ID already has one).
     *
     * E-mail, sent automatically to the address in the application: with a new
     * account, one welcome e-mail holding the acceptance, the meeting and the
     * username and temporary password (AccountService); otherwise the acceptance
     * with the meeting.
     */
    public function accept(Request $request, HousingApplication $application): JsonResponse
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
            'create_account' => ['sometimes', 'boolean'],
            'meeting_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.now()->addYear()->toDateString()],
            'meeting_time' => ['required', 'date_format:H:i'],
        ], [
            'meeting_date.after_or_equal' => 'The meeting cannot be in the past.',
        ]);
        $this->assertPending($application);
        if (Carbon::parse($data['meeting_date'].' '.$data['meeting_time'])->isPast()) {
            throw ApiError::make('apps.errMeetingPast', [], 'The meeting cannot be in the past.', 'meeting_time');
        }
        $names = ['en' => $application->full_name, 'ar' => $application->full_name_ar ?: $application->full_name];

        $result = DB::transaction(function () use ($application, $data, $request) {
            $application->update([
                'status' => 'accepted', 'decided_at' => now(), 'reviewed_by' => $request->user()->id,
                'decision_note' => $data['note'] ?? null,
                'meeting_date' => $data['meeting_date'], 'meeting_time' => $data['meeting_time'],
            ]);
            if (! ($data['create_account'] ?? true)) {
                return null;
            }
            $existing = Student::query()->withTrashed()->where('university_id', $application->university_id)->first();
            if ($existing) {
                $application->update(['student_id' => $existing->id]);

                return ['student' => $existing, 'password' => null, 'created' => false];
            }

            return $this->accounts->createFromApplication($application) + ['created' => true];
        });

        Activity::log('application_accepted', ['name' => $names]);
        if (! ($result['created'] ?? false)) {
            // A new account's welcome e-mail already carries the acceptance and the meeting.
            Mailer::send($application->email, 'application_accepted', [
                'name' => $names, 'ref' => $application->ref, 'note' => (string) $application->decision_note,
            ] + Formatting::meeting($application->fresh()));
        }

        return response()->json([
            'message' => 'Application accepted.',
            'data' => new ApplicationResource($application->fresh()),
            'student' => $result ? new StudentResource($result['student']->fresh()) : null,
            'account_created' => (bool) ($result['created'] ?? false),
            'credentials' => $result && $result['password'] ? ['username' => $application->university_id, 'password' => $result['password']] : null,
        ]);
    }

    public function reject(Request $request, HousingApplication $application): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:500']]);
        $this->assertPending($application);
        $application->update([
            'status' => 'rejected', 'decided_at' => now(), 'reviewed_by' => $request->user()->id, 'decision_note' => $data['note'],
        ]);
        $names = ['en' => $application->full_name, 'ar' => $application->full_name_ar ?: $application->full_name];
        Activity::log('application_rejected', ['name' => $names]);
        Mailer::send($application->email, 'application_rejected', ['name' => $names, 'ref' => $application->ref, 'note' => $data['note']]);

        return $this->saved(new ApplicationResource($application->fresh()), 'Application rejected.');
    }

    /** Creates the account of an application that was accepted without one. */
    public function createAccount(HousingApplication $application): JsonResponse
    {
        $result = $this->accounts->createFromApplication($application);

        return response()->json([
            'message' => 'Student account created.',
            'data' => new ApplicationResource($application->fresh()),
            'student' => new StudentResource($result['student']),
            'credentials' => ['username' => $application->university_id, 'password' => $result['password']],
        ], 201);
    }

    /** Deletes an application (archived, not erased). An account created from it stays. */
    public function destroy(HousingApplication $application): JsonResponse
    {
        $application->delete();
        Activity::log('application_deleted', ['name' => ['en' => $application->full_name, 'ar' => $application->full_name_ar ?: $application->full_name]]);

        return $this->done('Application deleted.');
    }

    private function assertPending(HousingApplication $application): void
    {
        if ($application->status !== 'pending') {
            throw ApiError::make('appDecided', ['status' => $application->status], 'This application was already decided.');
        }
    }
}
