<?php

namespace App\Http\Resources;

use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HealthRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $h = $this->resource;

        return [
            'id' => $h->id,
            'ref' => $h->ref,
            'student_id' => $h->student_id,
            'urgency' => $h->urgency,
            'symptoms' => $h->symptoms,
            'status' => $h->status,
            'appointment_at' => Fmt::dt($h->appointment_at),
            'note' => (string) $h->note,
            'created_at' => Fmt::dt($h->created_at),
            'updated_at' => Fmt::dt($h->updated_at),
        ];
    }
}
