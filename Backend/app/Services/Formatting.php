<?php

namespace App\Services;

use App\Models\HousingApplication;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Carbon;

/** Small helpers shared by services when they record names in activity entries and notifications. */
class Formatting
{
    /** A person's name in both languages: { en, ar }. */
    public static function names(User|Student|null $person): array
    {
        $user = $person instanceof Student ? $person->user : $person;
        if (! $user) {
            return ['en' => '', 'ar' => ''];
        }

        return ['en' => (string) $user->name, 'ar' => (string) ($user->name_ar ?: $user->name)];
    }

    /**
     * The meeting at the dorm office, written for an e-mail in both languages:
     * ['meeting_day' => {en: "Monday, 30 November 2026", ar: "الاثنين 30 تشرين الثاني 2026"},
     *  'meeting_time' => {en: "10:30 AM", ar: "10:30 ص"}].
     */
    public static function meeting(HousingApplication $application): array
    {
        if (! $application->meeting_date || ! $application->meeting_time) {
            return ['meeting_day' => '', 'meeting_time' => ''];
        }
        $day = $application->meeting_date->toDateString();
        $time = substr((string) $application->meeting_time, 0, 5);

        return [
            'meeting_day' => ['en' => self::day($day, 'en'), 'ar' => self::day($day, 'ar')],
            'meeting_time' => ['en' => self::clock($time, 'en'), 'ar' => self::clock($time, 'ar')],
        ];
    }

    /** "2026-11-30" -> "Monday, 30 November 2026" / "الاثنين 30 تشرين الثاني 2026". */
    public static function day(string $date, string $lang): string
    {
        $at = Carbon::parse($date);

        return $lang === 'ar' ? $at->locale('ar_LB')->translatedFormat('l j F Y') : $at->locale('en')->translatedFormat('l, j F Y');
    }

    /** "10:30" -> "10:30 AM" / "10:30 ص". */
    public static function clock(string $time, string $lang): string
    {
        return Carbon::parse('2000-01-01 '.$time)->locale($lang === 'ar' ? 'ar_LB' : 'en')->translatedFormat('g:i A');
    }
}
