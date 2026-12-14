<?php

namespace App\Http\Requests\DungeonRoute;

/**
 * Deletes the bound route.
 */
class AjaxDungeonRouteDeleteFormRequest extends DungeonRouteAbilityFormRequest
{
    protected function getAbility(): string
    {
        return 'delete';
    }
}
