<?php

namespace App\Http\Resources;

use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Announcements, dorm rules, menus, ratings, technicians and other simple records:
 * their columns as they are, with dates in the frontend's format.
 */
class ContentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $model = $this->resource;
        $out = $model->attributesToArray();
        unset($out['deleted_at'], $out['created_by']);
        foreach ($model->getCasts() as $key => $cast) {
            if (! array_key_exists($key, $out) || $out[$key] === null) {
                continue;
            }
            if ($cast === 'date') {
                $out[$key] = Fmt::date($model->{$key});
            } elseif ($cast === 'datetime') {
                $out[$key] = Fmt::dt($model->{$key});
            }
        }
        // Totals added by withSum() arrive as text (or null when there is nothing to add up).
        if (array_key_exists('portions', $out)) {
            $out['portions'] = (int) $out['portions'];
        }
        foreach (['created_at', 'updated_at'] as $key) {
            if (array_key_exists($key, $out)) {
                $out[$key] = Fmt::dt($model->{$key});
            }
        }

        return $out;
    }
}
