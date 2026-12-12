<?php

namespace App\Http\Requests\DungeonRoute;

/**
 * Claims the bound sandbox route for the caller.
 */
class DungeonRouteClaimFormRequest extends DungeonRouteAbilityFormRequest
{
    protected function getAbility(): string
    {
        return 'claim';
    }
}
