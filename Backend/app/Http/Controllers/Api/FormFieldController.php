<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FormFieldResource;
use App\Models\ApplicationFormField;
use App\Support\ApiError;
use App\Support\DefaultForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The housing application form the office edits (Application form page); the
 * public homepage draws its form from it (GET /api/public/site).
 *
 * - System fields create the student's account: they can be reworded and moved,
 *   never deleted or made optional.
 * - The other standard fields keep their type and choices.
 * - The office's own fields can be changed completely.
 */
class FormFieldController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        $field = DB::transaction(function () use ($data) {
            $field = new ApplicationFormField([
                'key' => 'custom_'.Str::lower(Str::random(10)),
                'builtin' => false, 'system' => false, 'lang' => null, 'ltr' => false,
                'placeholder_en' => '', 'placeholder_ar' => '',
                'position' => ApplicationFormField::query()->where('section', $data['section'])->count() + 1,
            ]);
            $field->fill($this->values($data, $field))->save();

            return $field;
        });

        return $this->saved(new FormFieldResource($field), 'Field added.', 201);
    }

    public function update(Request $request, ApplicationFormField $field): JsonResponse
    {
        $data = $this->validated($request, $field);
        DB::transaction(function () use ($data, $field) {
            $oldSection = $field->section;
            $moved = $oldSection !== $data['section'];
            $field->fill($this->values($data, $field));
            if ($moved) {
                $field->position = ApplicationFormField::query()->where('section', $data['section'])->count() + 1;
            }
            $field->save();
            if ($moved) {
                $this->renumber($oldSection);
            }
        });

        return $this->saved(new FormFieldResource($field->fresh()), 'Field saved.');
    }

    public function destroy(ApplicationFormField $field): JsonResponse
    {
        if ($field->system) {
            throw ApiError::make('fieldSystem', [], 'System fields cannot be deleted.');
        }
        DB::transaction(function () use ($field) {
            $field->delete();
            $this->renumber($field->section);
        });

        return $this->done('Field deleted.');
    }

    /** New order of one section: ids from first to last. */
    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'section' => ['required', Rule::in(config('dorm.form_sections'))],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct'],
        ]);
        $inSection = ApplicationFormField::query()->where('section', $data['section'])->pluck('id')->sort()->values()->all();
        $given = collect($data['ids'])->sort()->values()->all();
        if ($inSection !== $given) {
            throw ApiError::make('orderMismatch', [], 'The order must list every field of the section once.');
        }
        DB::transaction(function () use ($data) {
            foreach ($data['ids'] as $i => $id) {
                ApplicationFormField::query()->whereKey($id)->update(['position' => $i + 1]);
            }
        });
        \App\Support\DataVersion::touch();

        return response()->json(['message' => 'Order saved.', 'data' => FormFieldResource::collection(ApplicationFormField::ordered())]);
    }

    /** Puts the standard form back, as it was first set up. */
    public function reset(): JsonResponse
    {
        DB::transaction(function () {
            ApplicationFormField::query()->delete();
            foreach (DefaultForm::fields() as $field) {
                ApplicationFormField::create($field);
            }
        });

        return response()->json(['message' => 'Standard form restored.', 'data' => FormFieldResource::collection(ApplicationFormField::ordered())]);
    }

    private function validated(Request $request, ?ApplicationFormField $field): array
    {
        $data = $request->validate([
            'section' => ['required', Rule::in(config('dorm.form_sections'))],
            'type' => ['required', Rule::in(config('dorm.form_types'))],
            'required' => ['sometimes', 'boolean'],
            'label_en' => ['nullable', 'string', 'max:200'],
            'label_ar' => ['nullable', 'string', 'max:200'],
            'hint_en' => ['nullable', 'string', 'max:255'],
            'hint_ar' => ['nullable', 'string', 'max:255'],
            'options' => ['nullable', 'array', 'max:30'],
            'options.*.en' => ['nullable', 'string', 'max:120'],
            'options.*.ar' => ['nullable', 'string', 'max:120'],
        ]);
        if (trim((string) ($data['label_en'] ?? '')) === '' && trim((string) ($data['label_ar'] ?? '')) === '') {
            throw ApiError::make('aform.errLabel', [], 'Give the question in at least one language.', 'label_en');
        }
        $type = $field && $field->builtin ? $field->type : $data['type'];
        if (in_array($type, ['select', 'radio'], true) && ! ($field && $field->builtin) && count($data['options'] ?? []) < 2) {
            throw ApiError::make('aform.errOptions', [], 'A choice question needs at least two choices.', 'options_en');
        }

        return $data;
    }

    private function values(array $data, ApplicationFormField $field): array
    {
        $values = [
            'section' => $data['section'],
            'required' => $field->system ? true : (bool) ($data['required'] ?? false),
            'label_en' => (string) ($data['label_en'] ?? ''), 'label_ar' => (string) ($data['label_ar'] ?? ''),
            'hint_en' => (string) ($data['hint_en'] ?? ''), 'hint_ar' => (string) ($data['hint_ar'] ?? ''),
        ];
        if (! $field->builtin) {
            $values['type'] = $data['type'];
            if (in_array($data['type'], ['select', 'radio'], true)) {
                $before = $field->options ?? [];
                // A choice keeps its stored value, so earlier answers keep their meaning.
                $values['options'] = array_values(array_map(fn ($o, $i) => [
                    'value' => $before[$i]['value'] ?? 'option_'.($i + 1),
                    'en' => (string) ($o['en'] ?? ''), 'ar' => (string) ($o['ar'] ?? ''),
                ], $data['options'], array_keys($data['options'])));
            } else {
                $values['options'] = null;
            }
        }

        return $values;
    }

    private function renumber(string $section): void
    {
        ApplicationFormField::query()->where('section', $section)->orderBy('position')->get()
            ->each(fn ($f, $i) => $f->position === $i + 1 ?: $f->update(['position' => $i + 1]));
    }
}
