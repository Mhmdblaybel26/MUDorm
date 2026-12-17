<?php

namespace App\Http\Resources;

use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A stay in a room (the frontend's allocations collection). */
class AssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $a = $this->resource;

        return [
            'id' => $a->id,
            'student_id' => $a->student_id,
            'room_id' => $a->room_id,
            'start_date' => Fmt::date($a->start_date),
            'end_date' => Fmt::date($a->end_date),
            'status' => $a->status,
            'academic_year' => $a->academic_year,
            'semester' => $a->semester,
            'created_at' => Fmt::dt($a->created_at),
            'ended_at' => Fmt::dt($a->ended_at),
        ];
    }
}
