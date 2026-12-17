<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ContentResource;
use App\Models\Technician;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** The technicians maintenance requests are assigned to (managed in the console's Settings). */
class TechnicianController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->paginate(Technician::query()->orderBy('name'), ContentResource::class, $request);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->saved(new ContentResource(Technician::create($this->validated($request))), 'Technician added.', 201);
    }

    public function update(Request $request, Technician $technician): JsonResponse
    {
        $technician->update($this->validated($request));

        return $this->saved(new ContentResource($technician->fresh()), 'Technician saved.');
    }

    /** Requests assigned to a removed technician become unassigned (their history keeps the name). */
    public function destroy(Technician $technician): JsonResponse
    {
        $technician->delete();

        return $this->done('Technician removed.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:80'],
            'name_ar' => ['nullable', 'string', 'max:80'],
            'specialty' => ['required', Rule::in(config('dorm.technician_specialties'))],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9][0-9\s-]{6,18}$/'],
        ]);
    }
}
