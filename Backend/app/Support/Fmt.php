<?php

namespace App\Support;

use DateTimeInterface;

/**
 * How dates leave the API: local time without a zone, as the frontend has always
 * stored them ("2026-11-22T14:05:00", "2026-11-22"), so its string comparisons
 * and formatting keep working unchanged.
 */
class Fmt
{
    public static function dt(?DateTimeInterface $value): ?string
    {
        return $value?->format('Y-m-d\TH:i:s');
    }

    public static function date(?DateTimeInterface $value): ?string
    {
        return $value?->format('Y-m-d');
    }

    /** "14:05:00" -> "14:05" */
    public static function time(?string $value): ?string
    {
        return $value ? substr($value, 0, 5) : null;
    }

    /** A name in both languages, as stored in activity entries and notifications. */
    public static function names(?string $en, ?string $ar = null): array
    {
        return ['en' => (string) $en, 'ar' => (string) ($ar ?: $en)];
    }
}
