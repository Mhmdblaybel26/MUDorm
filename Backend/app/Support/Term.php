<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Academic years and semesters (the same rules as the frontend's data.js).
 *
 * A year has three semesters: Fall (Sep-Jan), Spring (Feb-mid June) and
 * Summer (mid June-Aug). A year is named by the calendar year it starts in:
 * 2026 is 2026-2027 (Fall 2026, Spring 2027, Summer 2027).
 */
class Term
{
    public const SEMESTERS = ['fall', 'spring', 'summer'];

    /** The academic year and semester a date falls in: ['year' => 2026, 'semester' => 'fall']. */
    public static function of($date): array
    {
        $day = CarbonImmutable::parse($date);
        $year = (int) $day->format('Y');
        $monthDay = $day->format('m-d');

        if ($monthDay >= '09-01') {
            return ['year' => $year, 'semester' => 'fall'];
        }
        if ($monthDay <= '01-31') {
            return ['year' => $year - 1, 'semester' => 'fall'];
        }

        return ['year' => $year - 1, 'semester' => $monthDay <= '06-15' ? 'spring' : 'summer'];
    }

    /** First and last day of a semester: ['from' => 'Y-m-d', 'to' => 'Y-m-d']. */
    public static function dates(int $year, string $semester): array
    {
        return match ($semester) {
            'fall' => ['from' => "$year-09-01", 'to' => ($year + 1).'-01-31'],
            'spring' => ['from' => ($year + 1).'-02-01', 'to' => ($year + 1).'-06-15'],
            default => ['from' => ($year + 1).'-06-16', 'to' => ($year + 1).'-08-31'],
        };
    }

    public static function current(): array
    {
        return self::of(now());
    }
}
