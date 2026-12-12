<?php

namespace App\Http\Requests\DungeonRoute;

/**
 * Applies the bound upgrade draft onto the route it upgrades.
 */
class DungeonRouteApplyUpgradeFormRequest extends DungeonRouteAbilityFormRequest
{
    protected function getAbility(): string
    {
        return 'applyUpgrade';
    }
}
