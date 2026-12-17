<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\HealthRequestResource;
use App\Http\Resources\MedicalProfileResource;
use App\Models\HealthRequest;
use App\Models\MedicalProfile;
use App\Models\Setting;
use App\Models\Student;
use App\Services\Activity;
use App\Services\Formatting;
use App\Services\Notifier;
use App\Support\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Health: the clinic details and hotline (office edits, everyone reads), doctor
 * consultation requests (students send and may cancel while pending; the office
 * schedules, completes or cancels them), and the medical profiles (students read
 * their own, only the office edits them).
 */
class HealthController extends Controller
{
    public function requests(Request $request): AnonymousResourceCollection
    {
        $query = HealthRequest::query()->orderByDesc('created_at');
        if (! $this->isAdmin($request)) {
            $query->where('student_id', $this->student($request)->id);
        }

        return $this->paginate($query, HealthRequestResource::class, $request);
    }

    public function storeRequest(Request $request): JsonResponse
    {
        $me = $this->student($request);
        $data = $request->validate([
            'urgency' => ['required', Rule::in(['normal', 'urgent'])],
            'symptoms' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        $health = HealthRequest::create($data + ['student_id' => $me->id, 'status' => 'pending']);
        $health->refresh();
        Activity::log('health_requested', ['name' => Formatting::names($me), 'ref' => $health->ref, 'urgency' => $health->urgency]);

        return $this->saved(new HealthRequestResource($health), 'Request sent.', 201);
    }

    public function cancelRequest(Request $request, HealthRequest $healthRequest): JsonResponse
    {
        $me = $this->student($request);
        if ($healthRequest->student_id !== $me->id) {
            throw new ApiError('notFound', [], 'This record does not exist.', 404);
        }
        if ($healthRequest->status !== 'pending') {
            throw ApiError::make('shealth.tooLate', ['ref' => $healthRequest->ref], 'The doctor already answered this request.');
        }
        $healthRequest->update(['status' => 'cancelled']);
        Activity::log('health_cancelled', ['name' => Formatting::names($me), 'ref' => $healthRequest->ref]);

        return $this->saved(new HealthRequestResource($healthRequest->fresh()), 'Request cancelled.');
    }

    /** Office: schedule, complete or cancel a request, with a note for the student. */
    public function updateRequest(Request $request, HealthRequest $healthRequest): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['pending', 'scheduled', 'done', 'cancelled'])],
            'appointment_at' => [Rule::requiredIf($request->input('status') === 'scheduled'), 'nullable', 'date_format:Y-m-d\TH:i'],
            'note' => [Rule::requiredIf($request->input('status') === 'cancelled'), 'nullable', 'string', 'max:1000'],
        ]);
        $healthRequest->update([
            'status' => $data['status'],
            'appointment_at' => $data['appointment_at'] ?? null,
            'note' => $data['note'] ?? null,
        ]);
        Activity::log('health_updated', ['ref' => $healthRequest->ref, 'status' => $data['status']]);
        Notifier::student($healthRequest->student, 'health_update', ['ref' => $healthRequest->ref, 'status' => $data['status'], 'note' => (string) ($data['note'] ?? '')]);

        return $this->saved(new HealthRequestResource($healthRequest->fresh()), 'Request saved.');
    }

    public function profiles(Request $request): AnonymousResourceCollection
    {
        $query = MedicalProfile::query()->orderBy('student_id');
        if (! $this->isAdmin($request)) {
            $me = $this->student($request);
            $me->profile();
            $query->where('student_id', $me->id);
        }

        return $this->paginate($query, MedicalProfileResource::class, $request);
    }

    public function updateProfile(Request $request, Student $student): JsonResponse
    {
        $data = $request->validate([
            'blood_type' => ['nullable', Rule::in(array_merge([''], config('dorm.blood_types')))],
            'allergies' => ['nullable', 'string', 'max:255'],
            'conditions' => ['nullable', 'string', 'max:255'],
            'medications' => ['nullable', 'string', 'max:255'],
            'emergency_name' => ['nullable', 'string', 'min:3', 'max:120'],
            'emergency_relation' => ['nullable', Rule::in(config('dorm.relations'))],
            'emergency_phone' => ['nullable', 'string', 'regex:/^\+?[0-9][0-9\s-]{6,18}$/'],
        ]);
        $profile = $student->profile();
        $profile->update(array_map(fn ($v) => (string) $v, $data));
        Activity::log('student_updated', ['name' => Formatting::names($student)]);
        Notifier::student($student, 'profile_updated');

        return $this->saved(new MedicalProfileResource($profile->fresh()), 'Profile saved.');
    }

    /** The dorm's emergency line and the on-site doctor, in both languages. */
    public function clinic(Request $request): JsonResponse
    {
        $data = $request->validate([
            'hotline' => ['required', 'string', 'regex:/^\+?[0-9][0-9\s-]{2,18}$/'],
            'doctor_en' => ['nullable', 'string', 'max:120'],
            'doctor_ar' => ['nullable', 'string', 'max:120'],
            'hours_en' => ['nullable', 'string', 'max:255'],
            'hours_ar' => ['nullable', 'string', 'max:255'],
        ]);
        $health = array_map(fn ($v) => (string) $v, $data + ['doctor_en' => '', 'doctor_ar' => '', 'hours_en' => '', 'hours_ar' => '']);
        Setting::put('health', $health);

        return $this->done('Clinic details saved.', ['health' => $health]);
    }
}
