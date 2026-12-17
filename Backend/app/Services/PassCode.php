<?php

namespace App\Services;

use App\Models\Student;

/**
 * The student's digital dorm pass. The code is signed by the server (HMAC with
 * the application key), so a gate reader can tell a real pass from a typed one.
 */
class PassCode
{
    public function code(Student $student): string
    {
        $room = $student->activeAssignment?->room;
        $base = $student->university_id.'-'.($room ? str_replace('-', '', $room->number) : '0000');

        return $base.'-'.$this->sign($base);
    }

    /** What the QR code holds: MUDORM|university ID|room|valid until|signed code. */
    public function payload(Student $student): string
    {
        $stay = $student->activeAssignment;

        return implode('|', ['MUDORM', $student->university_id, $stay?->room?->number ?? '-', $stay?->end_date?->toDateString() ?? '-', $this->code($student)]);
    }

    public function verify(string $code): bool
    {
        if (! preg_match('/^(\d{8}-[A-D0-9]{4})-([0-9A-F]{6})$/', $code, $m)) {
            return false;
        }

        return hash_equals($this->sign($m[1]), $m[2]);
    }

    private function sign(string $base): string
    {
        return strtoupper(substr(hash_hmac('sha256', $base, (string) config('app.key')), 0, 6));
    }
}
