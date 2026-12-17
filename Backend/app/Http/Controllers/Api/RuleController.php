<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ContentResource;
use App\Models\DormRule;
use App\Services\Activity;
use App\Services\Notifier;
use App\Support\ApiError;
use App\Support\DataVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/** Rules & guidelines: the office adds, edits, deletes and orders them; students read them. */
class RuleController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->paginate(DormRule::query()->orderBy('position'), ContentResource::class, $request);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $rule = DormRule::create($data + ['position' => (int) DormRule::query()->max('position') + 1]);
        $this->announce($rule);

        return $this->saved(new ContentResource($rule), 'Rule saved.', 201);
    }

    public function update(Request $request, DormRule $rule): JsonResponse
    {
        $rule->update($this->validated($request));
        $this->announce($rule);

        return $this->saved(new ContentResource($rule->fresh()), 'Rule saved.');
    }

    public function destroy(DormRule $rule): JsonResponse
    {
        DB::transaction(function () use ($rule) {
            $rule->delete();
            DormRule::query()->orderBy('position')->get()->each(fn ($r, $i) => $r->update(['position' => $i + 1]));
        });
        Activity::log('rule_deleted', ['title' => $rule->title_en ?: $rule->title_ar]);

        return $this->done('Rule deleted.');
    }

    /** ids: every rule, in the new order. */
    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer', 'distinct']]);
        $all = DormRule::query()->pluck('id')->sort()->values()->all();
        if ($all !== collect($data['ids'])->sort()->values()->all()) {
            throw ApiError::make('orderMismatch', [], 'The order must list every rule once.');
        }
        DB::transaction(function () use ($data) {
            foreach ($data['ids'] as $i => $id) {
                DormRule::query()->whereKey($id)->update(['position' => $i + 1]);
            }
        });
        DataVersion::touch();

        return response()->json(['message' => 'Order saved.', 'data' => ContentResource::collection(DormRule::query()->orderBy('position')->get())]);
    }

    private function announce(DormRule $rule): void
    {
        $title = $rule->title_en ?: $rule->title_ar;
        Activity::log('rule_saved', ['title' => $title]);
        Notifier::allStudents('rules_updated', ['title' => $title, 'id' => $rule->id]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title_en' => ['nullable', 'string', 'max:120'],
            'title_ar' => ['nullable', 'string', 'max:120'],
            'body_en' => ['nullable', 'string', 'max:3000'],
            'body_ar' => ['nullable', 'string', 'max:3000'],
        ]);
        foreach (['title', 'body'] as $base) {
            $data[$base.'_en'] = trim((string) ($data[$base.'_en'] ?? ''));
            $data[$base.'_ar'] = trim((string) ($data[$base.'_ar'] ?? ''));
            if ($data[$base.'_en'] === '' && $data[$base.'_ar'] === '') {
                throw ApiError::make('err.required', [], 'The '.$base.' is required.', $base);
            }
        }

        return $data;
    }
}
