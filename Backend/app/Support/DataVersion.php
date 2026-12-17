<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * A number that changes whenever any record changes. Open pages poll
 * GET /api/sync; when the number differs from the one they loaded with, they
 * fetch their data again and redraw (live updates without a reload).
 *
 * The new number is written once, when the request (and its transactions) is
 * finished, so a page never reloads half-written data.
 */
class DataVersion
{
    private const KEY = 'mudorm:data-version';

    private static bool $pending = false;

    public static function touch(): void
    {
        if (self::$pending) {
            return;
        }
        self::$pending = true;
        app()->terminating(function () {
            self::$pending = false;
            Cache::forever(self::KEY, (string) now()->getTimestampMs());
        });
    }

    public static function current(): string
    {
        return (string) Cache::rememberForever(self::KEY, fn () => (string) now()->getTimestampMs());
    }
}
