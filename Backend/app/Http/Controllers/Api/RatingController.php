<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ContentResource;
use App\Models\Room;
use App\Models\RoomRating;
use App\Services\Activity;
use App\Services\Notifier;
use App\Support\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Monthly room ratings (cleanliness and discipline, 1 to 10). The office records
 * them; residents see the ratings of their own room and are notified of new ones.
 */
class RatingController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = RoomRating::query()->orderByDesc('period')->orderBy('room_id');
        if (! $this->isAdmin($request)) {
            $query->where('room_id', $this->student($request)->activeAssignment?->room_id ?? 0);
        }

        return $this->paginate($query, ContentResource::class, $request);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $rating = RoomRating::create($data + ['rated_by' => $request->user()->name]);
        $this->announce($rating);

        return $this->saved(new ContentResource($rating), 'Rating saved.', 201);
    }

    public function update(Request $request, RoomRating $rating): JsonResponse
    {
        $rating->update($this->validated($request, $rating));
        $this->announce($rating);

        return $this->saved(new ContentResource($rating->fresh()), 'Rating saved.');
    }

    public function destroy(RoomRating $rating): JsonResponse
    {
        $rating->delete();

        return $this->done('Rating deleted.');
    }

    private function announce(RoomRating $rating): void
    {
        $room = $rating->room;
        Activity::log('rating_saved', ['room' => $room?->number]);
        $residents = $room ? $room->activeAssignments()->with('student.user')->get()->pluck('student') : collect();
        Notifier::students($residents, 'rating', ['room' => $room?->number, 'score' => $rating->cleanliness]);
    }

    private function validated(Request $request, ?RoomRating $rating = null): array
    {
        $data = $request->validate([
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'period' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'cleanliness' => ['required', 'integer', 'between:1,10'],
            'discipline' => ['required', 'integer', 'between:1,10'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);
        if ($data['period'] > now()->format('Y-m')) {
            throw ApiError::make('ratings.errFuture', [], 'A rating cannot be for a future month.', 'period');
        }
        $clash = RoomRating::query()->where('room_id', $data['room_id'])->where('period', $data['period'])
            ->when($rating, fn ($q) => $q->where('id', '!=', $rating->id))->exists();
        if ($clash) {
            throw ApiError::make('ratings.errDuplicate', ['room' => Room::query()->find($data['room_id'])?->number, 'month' => $data['period']], 'This room already has a rating for that month.', 'period');
        }

        return $data;
    }
}
