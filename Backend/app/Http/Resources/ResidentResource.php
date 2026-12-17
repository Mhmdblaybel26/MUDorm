<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Another resident as a student sees them (roommates, room swap partners):
 * name, photo and room only. No contact, health or account details.
 */
class ResidentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $s = $this->resource;

        return [
            'id' => $s->id,
            'name' => $s->user?->name,
            'name_ar' => $s->user?->name_ar,
            'gender' => $s->gender,
            'major' => $s->major,
            'year' => $s->year,
            'avatar' => $s->user?->avatarUrl(),
            'status' => $s->user?->status,
        ];
    }
}
