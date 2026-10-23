<?php

namespace App\Policies\V1;

use App\Models\Record;
use App\Models\User;

/**
 * Authorization rules for records. Each method returns true (allowed) or false (denied).
 */
class RecordPolicy
{
    /**
     * May this user update this record? Only its owner may (for now).
     */
    public function update(User $user, Record $record): bool
    {
        return $user->id === $record->user_id;
    }
}
