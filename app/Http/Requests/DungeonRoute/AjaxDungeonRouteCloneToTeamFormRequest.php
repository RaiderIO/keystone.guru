<?php

namespace App\Http\Requests\DungeonRoute;

/**
 * Clones the bound route into a team.
 */
class AjaxDungeonRouteCloneToTeamFormRequest extends DungeonRouteAbilityFormRequest
{
    protected function getAbility(): string
    {
        return 'clone';
    }
}
