<?php

namespace App\Features;

use App\Models\Feature\Feature;
use App\Models\User;

/**
 * Gates the creator podium: the revamped public profile (bio, socials, pinned routes), the creator
 * directory, and the featured-creators rail on the per-dungeon route page.
 */
class CreatorProfiles
{
    /**
     * Resolve the feature's initial value.
     */
    public function resolve(?User $user): bool
    {
        return Feature::getAudience(self::class)->includes($user);
    }
}
