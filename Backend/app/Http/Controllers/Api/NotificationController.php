<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\NotificationResource;
use App\Models\ActivityLog;
use App\Models\EmailLog;
use App\Services\ExamReminders;
use App\Support\DataVersion;
use App\Support\Fmt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Notifications and live updates.
 *
 * - GET /api/sync is polled by every open page (every few seconds). It answers
 *   with the data version (when it changes, the page reloads its lists), the
 *   number of unread notifications and the newest one, so the page can ring the
 *   bell and show a browser notification.
 * - Students: their own in-app notifications, read / read all.
 * - The office: the activity feed (audit trail) and its "seen" mark, and the
 *   e-mail log (which e-mails went out, were logged locally, or failed).
 */
class NotificationController extends Controller
{
    public function sync(Request $request, ExamReminders $reminders): JsonResponse
    {
        $user = $request->user();
        if ($user->isStudent()) {
            $reminders->sendDueAtMostHourly();
            $latest = $user->notifications()->latest()->first();

            return response()->json([
                'version' => DataVersion::current(),
                'unread' => $user->unreadNotifications()->count(),
                'latest' => $latest ? new NotificationResource($latest) : null,
                'now' => now()->format('Y-m-d\TH:i:s'),
            ]);
        }

        $seen = $user->notifications_seen_at;
        $latest = ActivityLog::query()->latest('created_at')->latest('id')->first();

        return response()->json([
            'version' => DataVersion::current(),
            'unread' => ActivityLog::query()->when($seen, fn ($q) => $q->where('created_at', '>', $seen))
                ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))->count(),
            'latest' => $latest ? new ActivityResource($latest) : null,
            'now' => now()->format('Y-m-d\TH:i:s'),
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        return $this->paginate($request->user()->notifications()->latest(), NotificationResource::class, $request);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        return $this->done('Read.');
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);
        DataVersion::touch();

        return $this->done('All read.');
    }

    /** The office's activity feed, newest first. */
    public function activity(Request $request): AnonymousResourceCollection
    {
        return $this->paginate(ActivityLog::query()->latest('created_at')->latest('id'), ActivityResource::class, $request);
    }

    public function activitySeen(Request $request): JsonResponse
    {
        $request->user()->forceFill(['notifications_seen_at' => now()])->save();

        return $this->done('Seen.', ['notifications_seen_at' => Fmt::dt(now())]);
    }

    public function emailLogs(Request $request): JsonResponse
    {
        $logs = EmailLog::query()->latest('created_at')->latest('id')
            ->paginate(min(self::MAX_PER_PAGE, max(1, $request->integer('per_page', self::PER_PAGE))));

        return response()->json([
            'data' => collect($logs->items())->map(fn ($l) => [
                'id' => $l->id, 'to' => $l->to, 'type' => $l->type, 'subject' => $l->subject,
                'status' => $l->status, 'error' => $l->error, 'at' => Fmt::dt($l->created_at),
            ]),
            'meta' => ['current_page' => $logs->currentPage(), 'last_page' => $logs->lastPage(), 'total' => $logs->total()],
            'mailer' => config('mail.default'),
            // The address e-mails are sent from (the dorm's Gmail account).
            'from' => config('mail.from.address'),
            // Gmail chosen but its App Password still missing in .env: e-mails wait in the log.
            'gmail_waiting' => (bool) config('dorm.gmail_waiting'),
        ]);
    }
}
