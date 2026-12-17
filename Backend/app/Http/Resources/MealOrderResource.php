<?php

namespace App\Http\Resources;

use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One dish of a meal reservation, flattened to the shape of the frontend's
 * orders collection: { id, student_id, menu_id, date, meal, portions, status }.
 */
class MealOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $item = $this->resource;
        $reservation = $item->reservation;

        return [
            'id' => $item->id,
            'reservation_id' => $item->meal_reservation_id,
            'student_id' => $reservation?->student_id,
            'menu_id' => $item->menu_id,
            'date' => Fmt::date($reservation?->date),
            'meal' => $reservation?->meal,
            'portions' => $item->portions,
            'status' => $item->status,
            'created_at' => Fmt::dt($item->updated_at),
        ];
    }
}
