<?php

namespace App\Http\Resources;

use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmergencyCaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $e = $this->resource;

        return [
            'id' => $e->id,
            'ref' => $e->ref,
            'student_id' => $e->student_id,
            'health_request_id' => $e->health_request_id,
            'category' => $e->category,
            'severity' => $e->severity,
            'title' => $e->title,
            'description' => $e->description,
            'action_taken' => (string) $e->action_taken,
            'status' => $e->status,
            'occurred_at' => Fmt::dt($e->occurred_at),
            'resolved_at' => Fmt::dt($e->resolved_at),
            'reported_by' => $e->reporter ? ['en' => $e->reporter->name, 'ar' => $e->reporter->name_ar ?: $e->reporter->name] : null,
            'created_at' => Fmt::dt($e->created_at),
            'updated_at' => Fmt::dt($e->updated_at),
        ];
    }
}
