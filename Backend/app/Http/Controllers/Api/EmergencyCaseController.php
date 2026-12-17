<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EmergencyCaseResource;
use App\Models\EmergencyCase;
use App\Services\Activity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Emergency cases: illness, injury and other situations the office handles.
 * Sensitive: the routes are administrator-only, and nothing here is ever sent to
 * students. Deleting archives the case (soft delete) so the record is kept.
 */
class EmergencyCaseController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = EmergencyCase::query()->with('reporter')
            ->orderByRaw("FIELD(status, 'open', 'monitoring', 'resolved')")->orderByDesc('occurred_at')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->integer('student_id')));

        return $this->paginate($query, EmergencyCaseResource::class, $request);
    }

    public function show(EmergencyCase $emergencyCase): EmergencyCaseResource
    {
        return new EmergencyCaseResource($emergencyCase->load('reporter'));
    }

    public function store(Request $request): JsonResponse
    {
        $case = EmergencyCase::create($this->validated($request) + ['reported_by' => $request->user()->id]);
        $case->refresh();
        Activity::log('emergency_opened', ['ref' => $case->ref, 'severity' => $case->severity]);

        return $this->saved(new EmergencyCaseResource($case->load('reporter')), 'Emergency case recorded.', 201);
    }

    public function update(Request $request, EmergencyCase $emergencyCase): JsonResponse
    {
        $data = $this->validated($request);
        $wasResolved = $emergencyCase->status === 'resolved';
        $data['resolved_at'] = $data['status'] === 'resolved' ? ($wasResolved ? $emergencyCase->resolved_at : now()) : null;
        $emergencyCase->update($data);
        if (! $wasResolved && $data['status'] === 'resolved') {
            Activity::log('emergency_resolved', ['ref' => $emergencyCase->ref]);
        }

        return $this->saved(new EmergencyCaseResource($emergencyCase->fresh()->load('reporter')), 'Emergency case saved.');
    }

    public function destroy(EmergencyCase $emergencyCase): JsonResponse
    {
        $emergencyCase->delete();

        return $this->done('Emergency case archived.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'health_request_id' => ['nullable', 'integer', 'exists:health_requests,id'],
            'category' => ['required', Rule::in(config('dorm.emergency_categories'))],
            'severity' => ['required', Rule::in(config('dorm.emergency_severities'))],
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'description' => ['required', 'string', 'min:5', 'max:3000'],
            'action_taken' => ['nullable', 'string', 'max:3000'],
            'status' => ['required', Rule::in(['open', 'monitoring', 'resolved'])],
            'occurred_at' => ['required', 'date_format:Y-m-d\TH:i', 'before_or_equal:'.now()->addMinutes(5)->format('Y-m-d\TH:i')],
        ]);
    }
}
