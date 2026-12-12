<?php

namespace App\Http\Requests\DungeonRoute;

/**
 * Clones the bound route into a new route of the caller's.
 */
class DungeonRouteCloneFormRequest extends DungeonRouteAbilityFormRequest
{
    protected function getAbility(): string
    {
        return 'clone';
    }
}
