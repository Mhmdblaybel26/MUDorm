<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Support\ApiError;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Shared helpers of the API controllers.
 *
 * Responses are always JSON:
 *   lists     { data: [...], meta: { current_page, last_page, per_page, total }, links }
 *   records   { data: {...} } (+ "message" after a change)
 *   refusals  { message, code, params } with 4xx (see App\Support\ApiError)
 *   invalid   { message, errors: { field: [...] } } with 422 (Laravel validation)
 */
abstract class Controller
{
    /** Default and largest page sizes. The pages ask for large pages and filter in the browser. */
    protected const PER_PAGE = 25;

    protected const MAX_PER_PAGE = 500;

    protected function paginate(Builder $query, string $resource, Request $request): AnonymousResourceCollection
    {
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) $request->integer('per_page', self::PER_PAGE)));

        return $resource::collection($query->paginate($perPage)->withQueryString());
    }

    protected function saved($resource, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['message' => $message, 'data' => $resource], $status);
    }

    protected function done(string $message, array $extra = []): JsonResponse
    {
        return response()->json(array_merge(['message' => $message], $extra));
    }

    /** The student profile of the signed-in student (403 for anyone else). */
    protected function student(Request $request): Student
    {
        $student = $request->user()?->student;
        if (! $student) {
            throw new ApiError('forbidden', [], 'Only students can do this.', 403);
        }

        return $student;
    }

    protected function isAdmin(Request $request): bool
    {
        return (bool) $request->user()?->isAdmin();
    }

    /** Stores an uploaded image on the public disk and returns its path. */
    protected function storeImage($file, string $folder): string
    {
        return $file->store($folder, 'public');
    }
}
