<?php

namespace App\Features;

use App\Models\Feature\Feature;
use App\Models\User;

/**
 * Draws the line between a route's pulls along the walk graph: how players actually walk to the next pull, instead
 * of a straight line through walls. Pulls the walk graph cannot connect keep their straight line.
 */
class WalkGraphKillZonePaths
{
    /**
     * Resolve the feature's initial value.
     */
    public function resolve(?User $user): bool
    {
        return Feature::getAudience(self::class)->includes($user);
    }
}
