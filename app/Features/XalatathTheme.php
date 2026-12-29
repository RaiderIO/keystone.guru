<?php

namespace App\Features;

use App\Models\Feature\Feature;
use App\Models\User;

class XalatathTheme
{
    /**
     * Resolve the feature's initial value.
     */
    public function resolve(?User $user): bool
    {
        return Feature::getAudience(self::class)->includes($user);
    }
}
