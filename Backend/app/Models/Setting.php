<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Values the office changes: the meal deadline and the clinic details. */
class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public const DEFAULTS = [
        'meal_cutoff' => '20:00',
        // The dorm's own emergency line and the on-site doctor (empty until the office fills them in).
        'health' => ['hotline' => '', 'doctor_en' => '', 'doctor_ar' => '', 'hours_en' => '', 'hours_ar' => ''],
    ];

    public static function get(string $key): mixed
    {
        $row = static::query()->where('key', $key)->first();

        return $row ? $row->value : (self::DEFAULTS[$key] ?? null);
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /** Every setting, with the defaults for those never saved. */
    public static function allValues(): array
    {
        $saved = static::query()->pluck('value', 'key')->all();

        return array_merge(self::DEFAULTS, $saved);
    }
}
