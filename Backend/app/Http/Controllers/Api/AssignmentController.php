<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AssignmentResource;
use App\Models\RoomAssignment;
use App\Models\Student;
use App\Services\Activity;
use App\Services\AllocationService;
use App\Services\Formatting;
use App\Services\Notifier;
use App\Support\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Room assignments (stays). The administrator assigns, moves and ends stays;
 * all the capacity and room rules are in AllocationService.
 *
 * A student receives their own stays and the active stays of the other residents
 * (which room each resident is in), for roommates and room swaps.
 */
class AssignmentController extends Controller
{
    public function __construct(private AllocationService $allocations) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = RoomAssignment::query()->orderByDesc('id');
        if (! $this->isAdmin($request)) {
            // Own stays, and where the residents of the student's wings live (roommates, swaps).
            $me = $this->student($request);
            $query->where(fn ($q) => $q->where('student_id', $me->id)
                ->orWhere(fn ($a) => $a->where('status', 'active')->whereHas('student', fn ($s) => $s->where('gender', $me->gender))));
        }

        return $this->paginate($query, AssignmentResource::class, $request);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after:start_date'],
            'academic_year' => ['nullable', 'integer', 'between:2000,2100', 'required_with:semester'],
            'semester' => ['nullable', Rule::in(['fall', 'spring', 'summer'])],
        ]);
        $result = $this->allocations->assign($data, $request->user()->id);
        $assignment = $result['assignment']->fresh();
        $student = Student::query()->find($data['student_id']);
        $room = $assignment->room?->number;

        if ($result['updated']) {
            Activity::log('allocation_created', ['name' => Formatting::names($student), 'room' => $room]);
        } elseif ($result['moved']) {
            Activity::log('allocation_moved', ['name' => Formatting::names($student), 'from' => $result['from'], 'room' => $room]);
            Notifier::student($student, 'room_allocated', ['room' => $room]);
        } else {
            Activity::log('allocation_created', ['name' => Formatting::names($student), 'room' => $room]);
            Notifier::student($student, 'room_allocated', ['room' => $room]);
        }

        return response()->json([
            'message' => 'Room assigned.',
            'data' => new AssignmentResource($assignment),
            'moved' => $result['moved'],
            'updated' => $result['updated'],
            'from' => $result['from'],
        ], $result['updated'] ? 200 : 201);
    }

    public function end(RoomAssignment $assignment): JsonResponse
    {
        if (! $this->allocations->end($assignment)) {
            throw ApiError::make('stayNotActive', [], 'This stay has already ended.');
        }
        $assignment->refresh();
        $room = $assignment->room?->number;
        Activity::log('allocation_ended', ['name' => Formatting::names($assignment->student), 'room' => $room]);
        Notifier::student($assignment->student, 'room_ended', ['room' => $room]);

        return $this->saved(new AssignmentResource($assignment), 'Stay ended.');
    }
}
