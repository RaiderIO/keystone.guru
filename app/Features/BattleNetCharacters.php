<?php

namespace App\Features;

use App\Models\Feature\Feature;
use App\Models\Laratrust\Role;
use App\Models\User;

/**
 * Gates linking a Battle.net account to a Keystone.guru account, and everything built on the World of Warcraft
 * characters it brings along. Logging in with Battle.net is separate and not affected.
 */
class BattleNetCharacters
{
    /**
     * Resolve the feature's initial value.
     */
    public function resolve(?User $user): bool
    {
        // If the admin can't do it, we have disabled it entirely. So you can't do it either
        if (!Feature::getAdminValue(self::class)) {
            return false;
        }

        // Ok, feature is enabled, now check if YOU can do it
        return $user?->hasRole(Role::ROLES_EARLY_ACCESS) ?? false;
    }
}
