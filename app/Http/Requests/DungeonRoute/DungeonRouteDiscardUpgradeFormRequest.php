<?php

namespace App\Http\Requests\DungeonRoute;

/**
 * Discards the bound upgrade draft.
 */
class DungeonRouteDiscardUpgradeFormRequest extends DungeonRouteAbilityFormRequest
{
    protected function getAbility(): string
    {
        return 'discardUpgrade';
    }
}
