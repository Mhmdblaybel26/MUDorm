<?php

namespace App\Services;

use App\Models\Room;
use App\Models\RoomAssignment;
use App\Models\Student;
use App\Support\ApiError;
use App\Support\Term;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Rooms and stays. The rules, all checked inside one transaction that locks the
 * room (and the student's current stay) so two offices clicking at the same time
 * can never overfill a room:
 *
 * - a room never receives more residents than its capacity;
 * - a closed room (maintenance, unavailable, uninhabitable) accepts nobody;
 * - a student has at most one active stay (also a UNIQUE index in the database);
 *   moving a student ends the old stay and frees that bed;
 * - only active accounts can be placed;
 * - "full" is never chosen by hand: it follows the number of residents.
 *
 * Refusals throw App\Support\ApiError with the frontend's error keys
 * (roomFull, roomMaintenance, ...).
 */
class AllocationService
{
    public function syncStatus(?Room $room): void
    {
        if (! $room || $room->isClosed()) {
            return;
        }
        $status = $room->activeAssignments()->count() >= $room->capacity ? 'full' : 'available';
        if ($room->status !== $status) {
            $room->forceFill(['status' => $status])->save();
        }
    }

    /**
     * input: student_id, room_id, start_date, end_date, optional academic_year + semester.
     * Returns ['assignment' => RoomAssignment, 'moved' => bool, 'updated' => bool, 'from' => ?string].
     */
    public function assign(array $input, ?int $byUserId = null): array
    {
        try {
            return DB::transaction(fn () => $this->assignLocked($input, $byUserId));
        } catch (UniqueConstraintViolationException) {
            // Another request placed this student in the same instant.
            throw ApiError::make('alreadyAssigned', [], 'The student already has an active room.');
        }
    }

    private function assignLocked(array $input, ?int $byUserId): array
    {
        $student = Student::query()->lockForUpdate()->find($input['student_id']);
        $room = Room::query()->lockForUpdate()->find($input['room_id']);
        if (! $student || ! $student->isActive()) {
            throw ApiError::make('studentNotApproved', [], 'Only active student accounts can be given a room.', 'student_id');
        }
        if (! $room) {
            throw ApiError::make('roomMissing', [], 'The room does not exist.', 'room_id');
        }
        if ($input['end_date'] <= $input['start_date']) {
            throw ApiError::make('dates', [], 'The last day must be after the first day.', 'end_date');
        }
        if ($room->isClosed()) {
            throw ApiError::make('roomMaintenance', ['room' => $room->number, 'status' => $room->status], 'The room is closed to new residents.', 'room_id');
        }

        $current = RoomAssignment::query()->where('student_id', $student->id)->where('status', 'active')->lockForUpdate()->first();
        $sameRoom = $current && $current->room_id === $room->id;
        $used = $room->activeAssignments()->count() - ($sameRoom ? 1 : 0);
        if ($used >= $room->capacity) {
            throw ApiError::make('roomFull', ['room' => $room->number, 'used' => $used, 'capacity' => $room->capacity], 'The room is full.', 'room_id');
        }

        // A stay belongs to the semester the office picked, or to the one its first day falls in.
        $term = ! empty($input['semester'])
            ? ['year' => (int) $input['academic_year'], 'semester' => $input['semester']]
            : Term::of($input['start_date']);

        if ($sameRoom) {
            $current->update([
                'start_date' => $input['start_date'], 'end_date' => $input['end_date'],
                'academic_year' => $term['year'], 'semester' => $term['semester'],
            ]);

            return ['assignment' => $current, 'moved' => false, 'updated' => true, 'from' => null];
        }

        $from = null;
        if ($current) {
            $from = $current->room;
            $current->update([
                'status' => 'ended',
                'ended_at' => now(),
                'end_date' => min($input['start_date'], $current->end_date->toDateString()),
            ]);
            $this->syncStatus($from);
        }
        $assignment = RoomAssignment::create([
            'student_id' => $student->id, 'room_id' => $room->id,
            'start_date' => $input['start_date'], 'end_date' => $input['end_date'], 'status' => 'active',
            'academic_year' => $term['year'], 'semester' => $term['semester'], 'assigned_by' => $byUserId,
        ]);
        $this->syncStatus($room);

        return ['assignment' => $assignment, 'moved' => (bool) $current, 'updated' => false, 'from' => $from?->number];
    }

    /** Ends a stay now (or on $lastDay when it is earlier than the planned end). */
    public function end(RoomAssignment $assignment, ?string $lastDay = null): bool
    {
        return DB::transaction(function () use ($assignment, $lastDay) {
            $assignment = RoomAssignment::query()->lockForUpdate()->find($assignment->id);
            if (! $assignment || $assignment->status !== 'active') {
                return false;
            }
            $day = $lastDay ?: now()->toDateString();
            $assignment->update([
                'status' => 'ended',
                'ended_at' => now(),
                'end_date' => $assignment->end_date->toDateString() > $day ? $day : $assignment->end_date,
            ]);
            $this->syncStatus($assignment->room);

            return true;
        });
    }

    /** Exchanges the rooms of two residents. Capacity is unchanged by a swap. */
    public function swap(int $requesterId, int $targetId): array
    {
        return DB::transaction(function () use ($requesterId, $targetId) {
            $a = RoomAssignment::query()->where('student_id', $requesterId)->where('status', 'active')->lockForUpdate()->first();
            $b = RoomAssignment::query()->where('student_id', $targetId)->where('status', 'active')->lockForUpdate()->first();
            if (! $a || ! $b) {
                throw ApiError::make('swapNoRoom', [], 'Both students need a room.');
            }
            if ($a->room_id === $b->room_id) {
                throw ApiError::make('swapSameRoom', [], 'Both students live in the same room.');
            }
            if ($a->room?->isClosed() || $b->room?->isClosed()) {
                throw ApiError::make('swapMaintenance', [], 'One of the rooms is closed.');
            }
            [$roomA, $roomB] = [$a->room_id, $b->room_id];
            $a->update(['room_id' => $roomB]);
            $b->update(['room_id' => $roomA]);

            return ['roomA' => $a->fresh()->room?->number, 'roomB' => $b->fresh()->room?->number];
        });
    }
}
