<?php

namespace App\Services;

use App\Models\ExamSchedule;
use Illuminate\Support\Facades\Cache;

/**
 * Exam reminders: a notification (and e-mail copy) to the student a few days
 * before each exam, sent once.
 *
 * In production the scheduler runs `mudorm:exam-reminders` every hour. A local
 * WAMP install usually has no scheduler running, so the API also calls
 * sendDueAtMostHourly() when students poll for notifications; the cache lock makes
 * that cost nothing most of the time.
 */
class ExamReminders
{
    public function sendDue(): int
    {
        $until = now()->addDays((int) config('dorm.exam_reminder_days'))->toDateString();
        $due = ExamSchedule::query()
            ->whereNull('reminder_sent_at')
            ->whereDate('exam_date', '>=', now()->toDateString())
            ->whereDate('exam_date', '<=', $until)
            ->with('student.user')
            ->get();

        foreach ($due as $exam) {
            Notifier::student($exam->student, 'exam_reminder', [
                'title' => $exam->title,
                'date' => $exam->exam_date->toDateString(),
                'time' => $exam->start_time ? ' '.substr($exam->start_time, 0, 5) : '',
                'id' => $exam->id,
            ]);
            $exam->forceFill(['reminder_sent_at' => now()])->save();
        }

        return $due->count();
    }

    public function sendDueAtMostHourly(): void
    {
        if (Cache::add('mudorm:exam-reminders', true, now()->addHour())) {
            $this->sendDue();
        }
    }
}
