<?php

namespace App\Features;

use App\Models\Feature\Feature;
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
        return Feature::getAudience(self::class)->includes($user);
    }
}
