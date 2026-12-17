<?php

namespace App\Console\Commands;

use App\Services\ExamReminders;
use Illuminate\Console\Command;

class SendExamReminders extends Command
{
    protected $signature = 'mudorm:exam-reminders';

    protected $description = 'Notify students of exams in the next few days (each exam once)';

    public function handle(ExamReminders $reminders): int
    {
        $this->info($reminders->sendDue().' reminder(s) sent.');

        return self::SUCCESS;
    }
}
