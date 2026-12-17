<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SwapResource;
use App\Models\RoomSwapRequest;
use App\Models\Student;
use App\Services\Activity;
use App\Services\AllocationService;
use App\Services\Formatting;
use App\Services\Notifier;
use App\Support\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Room swaps: a resident asks the office to exchange rooms with another
 * resident of the same wings. One pending request at a time. When the office
 * approves, the two stays exchange rooms (capacity does not change).
 */
class SwapController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = RoomSwapRequest::query()->orderByDesc('created_at');
        if (! $this->isAdmin($request)) {
            $me = $this->student($request);
            $query->where(fn ($q) => $q->where('requester_id', $me->id)->orWhere('target_id', $me->id));
        }

        return $this->paginate($query, SwapResource::class, $request);
    }

    public function store(Request $request): JsonResponse
    {
        $me = $this->student($request);
        $data = $request->validate([
            'target_id' => ['required', 'integer', 'exists:students,id', Rule::notIn([$me->id])],
            'reason' => ['required', 'string', 'min:15', 'max:1000'],
        ]);
        $mine = $me->activeAssignment;
        $target = Student::query()->find($data['target_id']);
        $theirs = $target?->activeAssignment;
        if (! $mine || ! $theirs || ! $target->isActive() || $target->gender !== $me->gender) {
            throw ApiError::make('sswap.errTarget', [], 'Choose a resident of your wings.', 'target_id');
        }
        if ($mine->room_id === $theirs->room_id) {
            throw ApiError::make('swapSameRoom', [], 'You already share this room.', 'target_id');
        }
        if ($theirs->room?->isClosed() || $mine->room?->isClosed()) {
            throw ApiError::make('swapMaintenance', [], 'One of the rooms is closed.', 'target_id');
        }
        $pending = RoomSwapRequest::query()->where('requester_id', $me->id)->where('status', 'pending')->first();
        if ($pending) {
            throw ApiError::make('sswap.pendingTitle', ['ref' => $pending->ref], 'You already have a pending swap request.');
        }

        $swap = RoomSwapRequest::create([
            'requester_id' => $me->id, 'target_id' => $target->id,
            'requester_room_id' => $mine->room_id, 'target_room_id' => $theirs->room_id,
            'reason' => $data['reason'], 'status' => 'pending',
        ]);
        $swap->refresh();
        Activity::log('swap_submitted', ['name' => Formatting::names($me), 'other' => Formatting::names($target)]);
        Notifier::student($target, 'swap_request', ['name' => Formatting::names($me), 'ref' => $swap->ref]);

        return $this->saved(new SwapResource($swap), 'Request sent.', 201);
    }

    public function destroy(Request $request, RoomSwapRequest $swap): JsonResponse
    {
        $me = $this->student($request);
        if ($swap->requester_id !== $me->id) {
            throw new ApiError('notFound', [], 'This record does not exist.', 404);
        }
        if ($swap->status !== 'pending') {
            throw ApiError::make('sswap.tooLate', ['ref' => $swap->ref], 'This request was already decided.');
        }
        $swap->delete();

        return $this->done('Request withdrawn.');
    }

    public function decide(Request $request, RoomSwapRequest $swap, AllocationService $allocations): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        if ($swap->status !== 'pending') {
            throw ApiError::make('decided', ['status' => $swap->status], 'This request was already decided.');
        }

        DB::transaction(function () use ($swap, $data, $allocations) {
            if ($data['status'] === 'approved') {
                // Refused if either student moved since the request was sent.
                $a = $swap->requester->activeAssignment;
                $b = $swap->target->activeAssignment;
                if (! $a || ! $b || $a->room_id !== $swap->requester_room_id || $b->room_id !== $swap->target_room_id) {
                    throw ApiError::make('swapMoved', [], 'One of the students changed rooms since the request was sent.');
                }
                $allocations->swap($swap->requester_id, $swap->target_id);
            }
            $swap->update(['status' => $data['status'], 'note' => $data['note'] ?? null, 'decided_at' => now()]);
        });

        $params = ['name' => Formatting::names($swap->requester), 'other' => Formatting::names($swap->target)];
        Activity::log($data['status'] === 'approved' ? 'swap_approved' : 'swap_rejected', $params);
        foreach ([$swap->requester, $swap->target] as $student) {
            Notifier::student($student, 'swap_decision', ['status' => $data['status'], 'ref' => $swap->ref, 'note' => (string) ($data['note'] ?? '')]);
        }

        return $this->saved(new SwapResource($swap->fresh()), 'Decision saved.');
    }
}
