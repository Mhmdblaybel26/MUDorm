<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FormFieldResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only([
            'id', 'key', 'section', 'type', 'required', 'system', 'builtin', 'label_en', 'label_ar', 'hint_en', 'hint_ar',
            'placeholder_en', 'placeholder_ar', 'options', 'lang', 'ltr', 'position',
        ]);
    }
}
