<?php

namespace App\Services;

use App\Models\Student;
use App\Models\User;
use App\Notifications\DormAlert;
use Illuminate\Support\Collection;

/**
 * Sends a notification to students: in the app (database, the bell; the pages
 * poll for it and show a browser notification when allowed) and, for the event
 * types listed in MAIL_TYPES, an e-mail copy.
 *
 * Disabled accounts receive no notifications.
 */
class Notifier
{
    // Events important enough for an e-mail copy (lang/{en,ar}/mail.php has their texts).
    private const MAIL_TYPES = [
        'room_allocated', 'room_ended', 'complaint_status', 'leave_decision', 'swap_decision',
        'announcement', 'exam_reminder', 'health_update',
    ];

    public static function student(?Student $student, string $type, array $params = []): void
    {
        $user = $student?->user;
        if (! $user || ! $user->isActive() || $user->trashed()) {
            return;
        }
        $user->notify(new DormAlert($type, $params));
        if (in_array($type, self::MAIL_TYPES, true)) {
            Mailer::notification($user->email, $type, $params + ['name' => Formatting::names($user)], $user->id);
        }
    }

    /** The same notification to many students (announcements, rule changes). */
    public static function students(Collection $students, string $type, array $params = []): void
    {
        $students->each(fn (Student $s) => self::student($s, $type, $params));
    }

    /** Every active student account. */
    public static function allStudents(string $type, array $params = []): void
    {
        Student::query()->active()->with('user')->get()->each(fn (Student $s) => self::student($s, $type, $params));
    }

    public static function user(User $user, string $type, array $params = []): void
    {
        $user->notify(new DormAlert($type, $params));
    }
}
