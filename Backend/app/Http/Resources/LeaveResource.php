<?php

namespace App\Http\Resources;

use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeaveResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $l = $this->resource;

        return [
            'id' => $l->id,
            'ref' => $l->ref,
            'student_id' => $l->student_id,
            'type' => $l->type,
            'departure_date' => Fmt::date($l->departure_date),
            'departure_time' => Fmt::time($l->departure_time),
            'return_date' => Fmt::date($l->return_date),
            'return_time' => Fmt::time($l->return_time),
            'destination' => (string) $l->destination,
            'reason' => $l->reason,
            'status' => $l->status,
            'note' => (string) $l->note,
            'created_at' => Fmt::dt($l->created_at),
            'decided_at' => Fmt::dt($l->decided_at),
        ];
    }
}
