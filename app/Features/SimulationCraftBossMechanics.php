<?php

namespace App\Features;

use App\Models\Feature\Feature;
use App\Models\User;

/**
 * Applies the boss mechanics that `combatlog:buildencountermechanics` derives from combat logs to the
 * SimulationCraft export: adds, invulnerability windows and forced movement as child raid events of the boss pull,
 * shared health, friendly NPCs left out and affix-exempt NPCs scaled by the key level only.
 */
class SimulationCraftBossMechanics
{
    /**
     * Resolve the feature's initial value.
     */
    public function resolve(?User $user): bool
    {
        return Feature::getAudience(self::class)->includes($user);
    }
}
