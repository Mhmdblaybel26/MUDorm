<?php

namespace App\Http\Resources;

use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SwapResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $w = $this->resource;

        return [
            'id' => $w->id,
            'ref' => $w->ref,
            'requester_id' => $w->requester_id,
            'target_id' => $w->target_id,
            'requester_room_id' => $w->requester_room_id,
            'target_room_id' => $w->target_room_id,
            'reason' => $w->reason,
            'status' => $w->status,
            'note' => (string) $w->note,
            'created_at' => Fmt::dt($w->created_at),
            'decided_at' => Fmt::dt($w->decided_at),
        ];
    }
}
