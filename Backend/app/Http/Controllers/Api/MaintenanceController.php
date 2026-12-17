<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\MaintenanceResource;
use App\Models\MaintenanceNote;
use App\Models\MaintenanceRequest;
use App\Models\Technician;
use App\Services\Activity;
use App\Services\Formatting;
use App\Services\Notifier;
use App\Support\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Maintenance requests ("tickets").
 * Students send them about their room (with an optional photo), follow their
 * status, and may edit or withdraw one while it is still pending.
 * The office assigns a technician, changes the status and adds notes; each
 * change is written to the request's history and the student is notified.
 */
class MaintenanceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = MaintenanceRequest::query()->with('notes')->orderByDesc('created_at')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')));
        if (! $this->isAdmin($request)) {
            $query->where('student_id', $this->student($request)->id);
        }

        return $this->paginate($query, MaintenanceResource::class, $request);
    }

    public function show(Request $request, MaintenanceRequest $maintenance): MaintenanceResource
    {
        $this->authorizeOwner($request, $maintenance);

        return new MaintenanceResource($maintenance->load('notes'));
    }

    public function store(Request $request): JsonResponse
    {
        $me = $this->student($request);
        $data = $this->validated($request);
        $room = $me->activeAssignment?->room;
        if (! $room) {
            throw ApiError::make('maintNoRoom', [], 'Only residents with a room can send maintenance requests.');
        }
        $ticket = MaintenanceRequest::create([
            'student_id' => $me->id, 'room_id' => $room->id, 'category' => $data['category'],
            'description' => $data['description'], 'status' => 'pending',
            'image_path' => $request->hasFile('image') ? $this->storeImage($request->file('image'), 'maintenance') : null,
        ]);
        $ticket->refresh();
        Activity::log('complaint_created', ['name' => Formatting::names($me), 'ref' => $ticket->ref]);

        return $this->saved(new MaintenanceResource($ticket->load('notes')), 'Request sent.', 201);
    }

    /** The student edits their own request while it is pending. */
    public function updateOwn(Request $request, MaintenanceRequest $maintenance): JsonResponse
    {
        $this->authorizeOwner($request, $maintenance);
        $this->assertPending($maintenance);
        $data = $this->validated($request);
        $values = ['category' => $data['category'], 'description' => $data['description']];
        if ($request->hasFile('image') || $request->boolean('remove_image')) {
            if ($maintenance->image_path) {
                Storage::disk('public')->delete($maintenance->image_path);
            }
            $values['image_path'] = $request->hasFile('image') ? $this->storeImage($request->file('image'), 'maintenance') : null;
        }
        DB::transaction(function () use ($maintenance, $values) {
            $maintenance->update($values);
            MaintenanceNote::create(['maintenance_request_id' => $maintenance->id, 'author' => 'student', 'key' => 'smaint.noteEdited', 'created_at' => now()]);
        });

        return $this->saved(new MaintenanceResource($maintenance->fresh()->load('notes')), 'Request updated.');
    }

    /** The student withdraws a pending request. */
    public function destroy(Request $request, MaintenanceRequest $maintenance): JsonResponse
    {
        $this->authorizeOwner($request, $maintenance);
        $this->assertPending($maintenance);
        if ($maintenance->image_path) {
            Storage::disk('public')->delete($maintenance->image_path);
        }
        $maintenance->delete();

        return $this->done('Request withdrawn.');
    }

    /** Office: technician, status and a note. */
    public function update(Request $request, MaintenanceRequest $maintenance): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['pending', 'in_progress', 'resolved'])],
            'technician_id' => ['nullable', 'integer', 'exists:technicians,id'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        if ($data['status'] === 'resolved' && $maintenance->status !== 'resolved' && empty($data['note'])) {
            throw ApiError::make('complaints.errResolveNote', [], 'Say what was done before resolving the request.', 'note');
        }
        $techId = $data['technician_id'] ?? null;

        DB::transaction(function () use ($maintenance, $data, $techId) {
            $note = fn (array $values) => MaintenanceNote::create($values + ['maintenance_request_id' => $maintenance->id, 'author' => 'admin', 'created_at' => now()]);
            if ($techId !== $maintenance->technician_id) {
                $tech = $techId ? Technician::query()->find($techId) : null;
                $note($tech ? ['key' => 'complaints.noteAssigned', 'params' => ['name' => ['en' => $tech->name, 'ar' => $tech->name_ar ?: $tech->name]]] : ['key' => 'complaints.noteUnassigned']);
                $maintenance->technician_id = $techId;
                if ($tech) {
                    Notifier::student($maintenance->student, 'complaint_assigned', ['ref' => $maintenance->ref, 'name' => ['en' => $tech->name, 'ar' => $tech->name_ar ?: $tech->name]]);
                }
            }
            if ($data['status'] !== $maintenance->status) {
                $note(['key' => 'complaints.noteStatus', 'params' => ['status' => $data['status']]]);
                $maintenance->status = $data['status'];
                $maintenance->resolved_at = $data['status'] === 'resolved' ? now() : null;
                Activity::log($data['status'] === 'resolved' ? 'complaint_resolved' : 'complaint_updated', ['ref' => $maintenance->ref, 'status' => $data['status']]);
                Notifier::student($maintenance->student, 'complaint_status', ['ref' => $maintenance->ref, 'status' => $data['status']]);
            }
            if (! empty($data['note'])) {
                $note(['text' => $data['note']]);
            }
            $maintenance->touch();
            $maintenance->save();
        });

        return $this->saved(new MaintenanceResource($maintenance->fresh()->load('notes')), 'Request saved.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'category' => ['required', Rule::in(config('dorm.complaint_categories'))],
            'description' => ['required', 'string', 'min:10', 'max:1000'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,webp,gif', 'max:'.config('dorm.max_upload_kb')],
            'remove_image' => ['nullable', 'boolean'],
        ]);
    }

    private function authorizeOwner(Request $request, MaintenanceRequest $ticket): void
    {
        if (! $this->isAdmin($request) && $ticket->student_id !== $this->student($request)->id) {
            throw new ApiError('notFound', [], 'This record does not exist.', 404);
        }
    }

    private function assertPending(MaintenanceRequest $ticket): void
    {
        if ($ticket->status !== 'pending') {
            throw ApiError::make('smaint.tooLate', ['ref' => $ticket->ref], 'The office is already working on this request.');
        }
    }
}
