<?php

namespace App\Http\Resources;

use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MedicalProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $m = $this->resource;

        return [
            'student_id' => $m->student_id,
            'blood_type' => (string) $m->blood_type,
            'allergies' => (string) $m->allergies,
            'conditions' => (string) $m->conditions,
            'medications' => (string) $m->medications,
            'emergency_name' => (string) $m->emergency_name,
            'emergency_relation' => (string) $m->emergency_relation,
            'emergency_phone' => (string) $m->emergency_phone,
            'updated_at' => Fmt::dt($m->updated_at),
        ];
    }
}
