<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/** FR-15: records user actions such as logins, searches and questions. */
class ActivityLogger
{
    public static function log(string $action, ?Model $subject = null, array $details = [], ?int $userId = null): void
    {
        try {
            ActivityLog::create([
                'user_id' => $userId ?? request()?->user()?->id,
                'action' => $action,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'details' => $details ?: null,
                'ip_address' => request()?->ip(),
                'created_at' => now(),
            ]);
        } catch (Throwable) {
            // Logging must never break the request it describes.
        }
    }
}
