<?php

namespace App\Policies\V1;

use App\Models\Setting;
use App\Models\User;
use App\Permissions\V1\Abilities;

/**
 * Authorization rules for settings. Global settings may be changed only by staff
 * (librarians and managers); every signed-in user may save their own preferences.
 * Abilities come from the user's role (see Abilities::getAbilities).
 */
class SettingPolicy
{
    /** May the logged-in user change global settings? Librarians and managers only. */
    public function updateGlobal(User $user): bool
    {
        return $user->tokenCan(Abilities::UpdateGlobalSetting);
    }

    /** May the logged-in user save their own preferences? Any signed-in user. */
    public function updateMe(User $user): bool
    {
        return $user->tokenCan(Abilities::UpdateOwnSetting);
    }
}
