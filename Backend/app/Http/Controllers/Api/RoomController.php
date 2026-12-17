<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\RoomResource;
use App\Models\Room;
use App\Services\Activity;
use App\Services\AllocationService;
use App\Support\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Rooms & Capacity. Rules enforced here and in AllocationService:
 * - room numbers are unique and start with their wing letter (A-101);
 * - capacity can never drop below the number of current residents;
 * - a room with residents cannot be deleted;
 * - "full" is set automatically; the office chooses available, maintenance,
 *   unavailable or uninhabitable (the last three close the room to new residents).
 */
class RoomController extends Controller
{
    public function __construct(private AllocationService $allocations) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Room::query()->withCount('activeAssignments')->orderBy('number')
            ->when($request->filled('wing'), fn ($q) => $q->where('wing', $request->input('wing')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')));

        return $this->paginate($query, RoomResource::class, $request);
    }

    public function store(Request $request): JsonResponse
    {
        $room = $this->save($request, new Room);
        Activity::log('room_created', ['room' => $room->number]);

        return $this->saved(new RoomResource($room->loadCount('activeAssignments')), 'Room created.', 201);
    }

    public function update(Request $request, Room $room): JsonResponse
    {
        $room = $this->save($request, $room);
        Activity::log('room_updated', ['room' => $room->number]);

        return $this->saved(new RoomResource($room->loadCount('activeAssignments')), 'Room updated.');
    }

    public function destroy(Room $room): JsonResponse
    {
        $residents = $room->activeAssignments()->count();
        if ($residents) {
            throw ApiError::make('roomHasResidents', ['room' => $room->number, 'n' => $residents], 'A room with residents cannot be deleted.');
        }
        if ($room->photo_path) {
            Storage::disk('public')->delete($room->photo_path);
        }
        $number = $room->number;
        $room->delete();
        Activity::log('room_deleted', ['room' => $number]);

        return $this->done('Room deleted.');
    }

    private function save(Request $request, Room $room): Room
    {
        $request->merge(['number' => strtoupper(trim((string) $request->input('number')))]);
        $data = $request->validate([
            'number' => ['bail', 'required', 'regex:/^[A-D]-\d{3}$/', Rule::unique('rooms', 'number')->ignore($room->id)],
            'wing' => ['required', Rule::in(config('dorm.wings'))],
            'type' => ['required', Rule::in(array_keys(config('dorm.room_types')))],
            'capacity' => ['required', 'integer', 'between:1,4'],
            'status' => ['required', Rule::in(config('dorm.room_states'))],
            'notes' => ['nullable', 'string', 'max:300'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp,gif', 'max:'.config('dorm.max_upload_kb')],
            'remove_photo' => ['nullable', 'boolean'],
        ], [
            'number.regex' => 'Use the wing letter, a dash and three digits, for example A-101.',
            'number.unique' => 'Another room already has this number.',
        ]);
        if ($data['number'][0] !== $data['wing']) {
            throw ApiError::make('roomWing', ['wing' => $data['wing']], 'The room number must start with its wing letter.', 'number');
        }

        return DB::transaction(function () use ($request, $room, $data) {
            if ($room->exists) {
                $room = Room::query()->lockForUpdate()->find($room->id);
                $residents = $room->activeAssignments()->count();
                if ((int) $data['capacity'] < $residents) {
                    throw ApiError::make('capacityBelowResidents', ['n' => $residents], 'The capacity cannot be lower than the number of residents.', 'capacity');
                }
            }

            if ($request->hasFile('photo')) {
                if ($room->photo_path) {
                    Storage::disk('public')->delete($room->photo_path);
                }
                $room->photo_path = $this->storeImage($request->file('photo'), 'rooms');
            } elseif ($request->boolean('remove_photo') && $room->photo_path) {
                Storage::disk('public')->delete($room->photo_path);
                $room->photo_path = null;
            }

            // "available" is resolved to available or full by syncStatus below.
            $room->fill([
                'number' => $data['number'], 'wing' => $data['wing'], 'floor' => (int) $data['number'][2],
                'type' => $data['type'], 'capacity' => (int) $data['capacity'], 'status' => $data['status'],
                'notes' => $data['notes'] ?? null,
            ])->save();
            $this->allocations->syncStatus($room);

            return $room->fresh();
        });
    }
}
