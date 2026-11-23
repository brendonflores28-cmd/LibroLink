<?php

namespace App\Policies\V1;

use App\Models\Record;
use App\Models\User;
use App\Permissions\V1\Abilities;

/**
 * Authorization rules for records. Each method returns true (allowed) or false (denied).
 * The rules read the abilities that come from the user's role (see Abilities::getAbilities).
 */
class RecordPolicy
{
    /**
     * Every signed-in user may read records.
     */
    public function view(User $user, Record $record): bool
    {
        return true;
    }

    /**
     * May this user create a record? Needs the broad or the "own" create ability.
     */
    public function store(User $user): bool
    {
        return $user->tokenCan(Abilities::CreateRecord)
            || $user->tokenCan(Abilities::CreateOwnRecord);
    }

    /**
     * May this user update this record (PATCH)?
     */
    public function update(User $user, Record $record): bool
    {
        // Broad ability: any record
        if ($user->tokenCan(Abilities::UpdateRecord)) {
            return true;
        }

        // "Own" ability: only a record the user owns
        if ($user->tokenCan(Abilities::UpdateOwnRecord)) {
            return $user->id === $record->user_id;
        }

        return false;
    }

    /**
     * May this user replace this record (PUT)? Managers only.
     */
    public function replace(User $user, Record $record): bool
    {
        return $user->tokenCan(Abilities::ReplaceRecord);
    }

    /**
     * May this user delete this record?
     */
    public function delete(User $user, Record $record): bool
    {
        // Broad ability: any record
        if ($user->tokenCan(Abilities::DeleteRecord)) {
            return true;
        }

        // "Own" ability: only a record the user owns
        if ($user->tokenCan(Abilities::DeleteOwnRecord)) {
            return $user->id === $record->user_id;
        }

        return false;
    }

    /**
     * May this user upload the full-copy PDF? Librarians only.
     */
    public function upload(User $user, Record $record): bool
    {
        return $user->tokenCan(Abilities::UploadFile);
    }

    /**
     * May this user correct the extracted PDF text?
     */
    public function editText(User $user, Record $record): bool
    {
        return $user->tokenCan(Abilities::UpdateRecord);
    }

    /**
     * May this user ask to hold the full copy? Reviewers: any record. Authors: their own.
     */
    public function requestHold(User $user, Record $record): bool
    {
        return $user->tokenCan(Abilities::ReviewHold)
            || ($user->tokenCan(Abilities::RequestHold) && $user->id === $record->user_id);
    }
}
