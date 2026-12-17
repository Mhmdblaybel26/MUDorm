<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LeaveResource;
use App\Models\LeaveRequest;
use App\Services\Activity;
use App\Services\AllocationService;
use App\Services\Formatting;
use App\Services\Notifier;
use App\Support\ApiError;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Leave and departure requests, of two kinds:
 *
 * temporary  permission to leave or come back outside the gate hours, or to
 *            spend nights away: departure and return (date, optional time),
 *            destination and reason; at most 21 nights, never overlapping another
 *            request that was not rejected.
 * final      the student leaves the dormitory for good: departure date and reason.
 *            Approving it ends the student's stay (the bed is freed).
 *
 * Students send, edit and withdraw their own while pending; the office approves
 * or rejects with a note, and the student is notified of the decision.
 */
class LeaveRequestController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = LeaveRequest::query()->orderByDesc('created_at')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')));
        if (! $this->isAdmin($request)) {
            $query->where('student_id', $this->student($request)->id);
        }

        return $this->paginate($query, LeaveResource::class, $request);
    }

    public function store(Request $request): JsonResponse
    {
        $me = $this->student($request);
        if (! $me->activeAssignment) {
            throw ApiError::make('sleave.noRoomTitle', [], 'Only residents with a room can ask to leave.');
        }
        $data = $this->validated($request, $me->id);
        $leave = LeaveRequest::create($data + ['student_id' => $me->id, 'status' => 'pending']);
        $leave->refresh();
        Activity::log('leave_submitted', ['name' => Formatting::names($me), 'from' => $leave->departure_date->toDateString(), 'type' => $leave->type]);

        return $this->saved(new LeaveResource($leave), 'Request sent.', 201);
    }

    public function update(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $me = $this->own($request, $leaveRequest);
        $leaveRequest->update($this->validated($request, $me->id, $leaveRequest));

        return $this->saved(new LeaveResource($leaveRequest->fresh()), 'Request updated.');
    }

    public function destroy(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $this->own($request, $leaveRequest);
        $leaveRequest->delete();

        return $this->done('Request withdrawn.');
    }

    /** Office: approve or reject, with a note (required to reject). */
    public function decide(Request $request, LeaveRequest $leaveRequest, AllocationService $allocations): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        if ($leaveRequest->status !== 'pending') {
            throw ApiError::make('decided', ['status' => $leaveRequest->status], 'This request was already decided.');
        }

        $ended = DB::transaction(function () use ($leaveRequest, $data, $request, $allocations) {
            $leaveRequest->update([
                'status' => $data['status'], 'note' => $data['note'] ?? null,
                'decided_at' => now(), 'decided_by' => $request->user()->id,
            ]);
            // A final departure that is approved ends the stay on the departure day.
            $stay = $leaveRequest->student->activeAssignment;
            if ($data['status'] === 'approved' && $leaveRequest->type === 'final' && $stay) {
                $room = $stay->room?->number;

                return $allocations->end($stay, $leaveRequest->departure_date->toDateString()) ? $room : null;
            }

            return null;
        });

        $student = $leaveRequest->student;
        Activity::log($data['status'] === 'approved' ? 'leave_approved' : 'leave_rejected', ['name' => Formatting::names($student)]);
        Notifier::student($student, 'leave_decision', [
            'status' => $data['status'], 'from' => $leaveRequest->departure_date->toDateString(),
            'type' => $leaveRequest->type, 'note' => (string) ($data['note'] ?? ''),
        ]);
        if ($ended) {
            Activity::log('allocation_ended', ['name' => Formatting::names($student), 'room' => $ended]);
            Notifier::student($student, 'room_ended', ['room' => $ended]);
        }

        return $this->saved(new LeaveResource($leaveRequest->fresh()), 'Decision saved.');
    }

    private function validated(Request $request, int $studentId, ?LeaveRequest $editing = null): array
    {
        $today = now()->toDateString();
        $maxAhead = now()->addDays(config('dorm.leave_max_days_ahead'))->toDateString();
        $type = $request->input('type', $editing?->type ?? 'temporary');
        $final = $type === 'final';

        $data = $request->validate([
            'type' => ['sometimes', Rule::in(config('dorm.leave_types'))],
            'departure_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today, 'before_or_equal:'.$maxAhead],
            'departure_time' => ['nullable', 'date_format:H:i'],
            'return_date' => [$final ? 'prohibited' : 'required', 'nullable', 'date_format:Y-m-d', 'after_or_equal:departure_date'],
            'return_time' => [$final ? 'prohibited' : 'nullable', 'nullable', 'date_format:H:i'],
            'destination' => [$final ? 'nullable' : 'required', 'nullable', 'string', 'min:2', 'max:60'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'departure_date.after_or_equal' => 'The departure cannot be in the past.',
            'departure_date.before_or_equal' => 'Requests can be sent at most '.config('dorm.leave_max_days_ahead').' days ahead.',
            'return_date.after_or_equal' => 'The return must be after the departure.',
        ]);
        $data['type'] = $type;

        if (! $final) {
            $out = CarbonImmutable::parse($data['departure_date'].' '.($data['departure_time'] ?? '00:00'));
            $back = CarbonImmutable::parse($data['return_date'].' '.($data['return_time'] ?? ($data['return_date'] === $data['departure_date'] ? '23:59' : '00:00')));
            if ($back->lte($out)) {
                throw ApiError::make('sleave.errOrder', [], 'The return must be after the departure.', 'return_date');
            }
            $nights = CarbonImmutable::parse($data['departure_date'])->diffInDays($data['return_date']);
            if ($nights > config('dorm.leave_max_nights')) {
                throw ApiError::make('sleave.errLong', ['n' => config('dorm.leave_max_nights')], 'The leave is too long.', 'return_date');
            }
            $clash = LeaveRequest::query()->where('student_id', $studentId)->where('type', 'temporary')->where('status', '!=', 'rejected')
                ->when($editing, fn ($q) => $q->where('id', '!=', $editing->id))
                ->whereDate('departure_date', '<=', $data['return_date'])->whereDate('return_date', '>=', $data['departure_date'])
                ->get()
                ->first(fn ($l) => $data['departure_date'] < $l->return_date->toDateString() && $data['return_date'] > $l->departure_date->toDateString()
                    || $data['departure_date'] === $l->departure_date->toDateString());
            if ($clash) {
                throw ApiError::make('sleave.errOverlap', ['ref' => $clash->ref], 'Another request covers these dates.', 'departure_date');
            }
        } else {
            $data['return_date'] = null;
            $data['return_time'] = null;
            $open = LeaveRequest::query()->where('student_id', $studentId)->where('type', 'final')->where('status', 'pending')
                ->when($editing, fn ($q) => $q->where('id', '!=', $editing->id))->first();
            if ($open) {
                throw ApiError::make('sleave.errFinalPending', ['ref' => $open->ref], 'A final departure request is already waiting for a decision.', 'type');
            }
        }

        return $data;
    }

    /** The signed-in student's own pending request. */
    private function own(Request $request, LeaveRequest $leave)
    {
        $me = $this->student($request);
        if ($leave->student_id !== $me->id) {
            throw new ApiError('notFound', [], 'This record does not exist.', 404);
        }
        if ($leave->status !== 'pending') {
            throw ApiError::make('sleave.tooLate', ['ref' => $leave->ref], 'This request was already decided.');
        }

        return $me;
    }
}
