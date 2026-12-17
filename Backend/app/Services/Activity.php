<?php

namespace App\Services;

use App\Models\ActivityLog;

/**
 * The administrative audit trail. Every decision and change the office makes,
 * and every request students send, leaves an entry. The newest entries are the
 * office's activity feed (the bell in the console).
 *
 * params use the frontend's shapes: names as { en, ar }, codes as plain strings,
 * so the feed is shown in the reader's language.
 */
class Activity
{
    public static function log(string $type, array $params = []): ActivityLog
    {
        return ActivityLog::create([
            'user_id' => auth()->id(),
            'type' => $type,
            'params' => $params,
            'created_at' => now(),
        ]);
    }
}
