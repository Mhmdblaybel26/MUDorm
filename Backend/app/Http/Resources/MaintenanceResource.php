<?php

namespace App\Http\Resources;

use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A maintenance request with its history (the frontend's complaints collection). */
class MaintenanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $c = $this->resource;

        return [
            'id' => $c->id,
            'ref' => $c->ref,
            'student_id' => $c->student_id,
            'room_id' => $c->room_id,
            'category' => $c->category,
            'description' => $c->description,
            'image' => $c->imageUrl(),
            'status' => $c->status,
            'technician_id' => $c->technician_id,
            'created_at' => Fmt::dt($c->created_at),
            'updated_at' => Fmt::dt($c->updated_at),
            'resolved_at' => Fmt::dt($c->resolved_at),
            'notes' => $c->notes->map(fn ($n) => array_filter([
                'id' => $n->id,
                'at' => Fmt::dt($n->created_at),
                'by' => $n->author,
                'text' => $n->text,
                'key' => $n->key,
                'params' => $n->params,
            ], fn ($v) => $v !== null))->values(),
        ];
    }
}
