<?php

namespace App\Http\Resources;

use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One bell entry: { id, type, params, at, read }. The frontend writes the sentence. */
class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $n = $this->resource;

        return [
            'id' => $n->id,
            'type' => $n->data['type'] ?? $n->type,
            'params' => $n->data['params'] ?? [],
            'at' => Fmt::dt($n->created_at),
            'read' => $n->read_at !== null,
        ];
    }
}
