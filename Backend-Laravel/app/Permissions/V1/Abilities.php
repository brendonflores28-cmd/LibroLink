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

    // Full-copy PDF upload (librarians only)
    public const UploadFile = 'record:upload-file';

    // Access holds: authors request, librarians and managers review
    public const RequestHold = 'hold:request';
    public const ReviewHold = 'hold:review';

    // Sessions and audit trail (managers only)
    public const ManageSessions = 'session:manage';
    public const ViewReports = 'report:view';

    // User management abilities (managers only)
    public const CreateUser = 'user:create';
    public const UpdateUser = 'user:update';
    public const ReplaceUser = 'user:replace';
    public const DeleteUser = 'user:delete';

    // Settings: staff change global settings, any signed-in user saves their own
    public const UpdateGlobalSetting = 'setting:update-global';
    public const UpdateOwnSetting = 'setting:update-own';

    /**
     * Returns the list of abilities a user receives based on their role.
     * The same list is used by tokenCan() for both cookie sessions and Bearer tokens,
     * so the policies work consistently regardless of how the user signed in.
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
                self::ReviewHold,
                self::ManageSessions,
                self::ViewReports,
                self::UpdateGlobalSetting,
                self::UpdateOwnSetting,
            ];
        }

        // Librarians manage the collection and the full copies
        if ($user->role === 'librarian') {
            return [
                self::CreateRecord,
                self::UpdateRecord,
                self::ReplaceRecord,
                self::DeleteRecord,
                self::UploadFile,
                self::RequestHold,
                self::ReviewHold,
                self::UpdateGlobalSetting,
                self::UpdateOwnSetting,
            ];
        }

        // Faculty may also ask to hold the full copy of their own work
        if ($user->role === 'faculty') {
            return [
                self::CreateOwnRecord,
                self::UpdateOwnRecord,
                self::DeleteOwnRecord,
                self::RequestHold,
                self::UpdateOwnSetting,
            ];
        }

        // Regular users may only act on their own records
        return [
            self::CreateOwnRecord,
            self::UpdateOwnRecord,
            self::DeleteOwnRecord,
            self::UpdateOwnSetting,
        ];
    }
}
