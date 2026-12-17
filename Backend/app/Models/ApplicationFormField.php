<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One field of the housing application form the office edits. */
class ApplicationFormField extends Model
{
    protected $fillable = [
        'key', 'section', 'type', 'required', 'system', 'builtin', 'label_en', 'label_ar', 'hint_en', 'hint_ar',
        'placeholder_en', 'placeholder_ar', 'options', 'lang', 'ltr', 'position',
    ];

    protected function casts(): array
    {
        return [
            'required' => 'boolean',
            'system' => 'boolean',
            'builtin' => 'boolean',
            'ltr' => 'boolean',
            'options' => 'array',
            'position' => 'integer',
        ];
    }

    /** Fields in the order applicants see them: by section, then by position. */
    public static function ordered()
    {
        $sections = config('dorm.form_sections');

        return static::query()->orderBy('position')->get()
            ->sortBy(fn ($f) => [array_search($f->section, $sections, true), $f->position])
            ->values();
    }
}
