<?php

namespace App\Http\Resources;

use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoomResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            'id' => $r->id,
            'number' => $r->number,
            'wing' => $r->wing,
            'floor' => $r->floor,
            'type' => $r->type,
            'capacity' => $r->capacity,
            'status' => $r->status,
            'photo' => $r->photoUrl(),
            'notes' => (string) $r->notes,
            'occupied' => $r->active_assignments_count ?? $r->activeAssignments()->count(),
            'updated_at' => Fmt::dt($r->updated_at),
        ];
    }
}
