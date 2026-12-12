<?php

namespace App\Http\Requests\DungeonRoute;

/**
 * Creates, or returns to, an upgrade draft of the bound route.
 */
class DungeonRouteUpgradeFormRequest extends DungeonRouteAbilityFormRequest
{
    protected function getAbility(): string
    {
        return 'edit';
    }
}
