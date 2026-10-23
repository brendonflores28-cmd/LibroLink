<?php

namespace App\Permissions\V1;

use App\Models\User;

/**
 * Every ability name in one place, plus the rule that decides who receives which.
 * Format: resource:action. "own" means "only for things I own".
 */
final class Abilities
{
    // Record abilities
    public const CreateRecord = 'record:create';
    public const CreateOwnRecord = 'record:own:create';
    public const UpdateRecord = 'record:update';
    public const UpdateOwnRecord = 'record:own:update';
    public const ReplaceRecord = 'record:replace';
    public const DeleteRecord = 'record:delete';
    public const DeleteOwnRecord = 'record:own:delete';

    // User management abilities (managers only)
    public const CreateUser = 'user:create';
    public const UpdateUser = 'user:update';
    public const ReplaceUser = 'user:replace';
    public const DeleteUser = 'user:delete';

    /**
     * Returns the list of abilities a user receives. The list is written into the
     * JWT at login, so the policies can read it without querying the database.
     */
    public static function getAbilities(User $user): array
    {
        // Managers may act on anything
        if ($user->is_manager) {
            return [
                self::CreateRecord,
                self::UpdateRecord,
                self::ReplaceRecord,
                self::DeleteRecord,
                self::CreateUser,
                self::UpdateUser,
                self::ReplaceUser,
                self::DeleteUser,
            ];
        }

        // Regular users may only act on their own records
        return [
            self::CreateOwnRecord,
            self::UpdateOwnRecord,
            self::DeleteOwnRecord,
        ];
    }
}
