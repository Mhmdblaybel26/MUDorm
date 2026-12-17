<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ContentResource;
use App\Models\Announcement;
use App\Services\Activity;
use App\Services\Notifier;
use App\Support\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Announcements and activities (cultural, recreational, events, dorm news,
 * administrative notices). Students read them; a new announcement notifies
 * every active student (bell, browser notification, e-mail copy).
 * Text is typed once in Arabic or English (*_en / *_ar).
 */
class AnnouncementController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Announcement::query()->orderByDesc('pinned')->orderByDesc('date')->orderByDesc('id');

        return $this->paginate($query, ContentResource::class, $request);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $announcement = Announcement::create($data + ['created_by' => $request->user()->id]);
        $title = $data['title_en'] ?: $data['title_ar'];
        Activity::log('announcement_published', ['title' => $title]);
        Notifier::allStudents('announcement', ['title' => $title, 'id' => $announcement->id]);

        return $this->saved(new ContentResource($announcement->fresh()), 'Announcement published.', 201);
    }

    /** Full edit, or only { pinned } to pin / unpin. */
    public function update(Request $request, Announcement $announcement): JsonResponse
    {
        $data = $request->has('title_en') || $request->has('title_ar')
            ? $this->validated($request)
            : $request->validate(['pinned' => ['required', 'boolean']]);
        $announcement->update($data);

        return $this->saved(new ContentResource($announcement->fresh()), 'Announcement saved.');
    }

    public function destroy(Announcement $announcement): JsonResponse
    {
        $announcement->delete();

        return $this->done('Announcement deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title_en' => ['nullable', 'string', 'max:160'],
            'title_ar' => ['nullable', 'string', 'max:160'],
            'body_en' => ['nullable', 'string', 'max:5000'],
            'body_ar' => ['nullable', 'string', 'max:5000'],
            'date' => ['required', 'date_format:Y-m-d'],
            'pinned' => ['sometimes', 'boolean'],
        ]);
        foreach (['title', 'body'] as $base) {
            $data[$base.'_en'] = trim((string) ($data[$base.'_en'] ?? ''));
            $data[$base.'_ar'] = trim((string) ($data[$base.'_ar'] ?? ''));
            if ($data[$base.'_en'] === '' && $data[$base.'_ar'] === '') {
                throw ApiError::make('err.required', [], 'The '.$base.' is required.', $base);
            }
        }
        if (mb_strlen($data['title_en'] ?: $data['title_ar']) < 5) {
            throw ApiError::make('ann.errShort', [], 'The title is too short.', 'title');
        }
        $data['pinned'] = (bool) ($data['pinned'] ?? false);

        return $data;
    }
}
