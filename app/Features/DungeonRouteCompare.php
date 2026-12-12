<?php

namespace App\Features;

use App\Models\Feature\Feature;
use App\Models\Laratrust\Role;
use App\Models\User;

/**
 * Shows several routes of one dungeon together on one map: the route search page lets up to
 * keystoneguru.dungeon_route_compare.max_routes of its results be picked at once, and draws two or more of them as
 * overlays, each in its own colour.
 *
 * While in development this resolves only for admins, the internal team and beta testers, and only once an admin has
 * switched it on.
 */
class DungeonRouteCompare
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
