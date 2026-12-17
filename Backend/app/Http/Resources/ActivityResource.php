<?php

namespace App\Http\Resources;

use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActivityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'params' => $this->params ?? (object) [],
            'at' => Fmt::dt($this->created_at),
            // The administrator's own actions never count as unread in their bell.
            'by_me' => $this->user_id !== null && $this->user_id === $request->user()?->id,
        ];
    }
}
