<?php

namespace App\Http\Requests\DungeonRoute;

/**
 * Any action that only needs to see the bound route: favoriting it, exporting it, its map context.
 */
class DungeonRouteViewFormRequest extends DungeonRouteAbilityFormRequest
{
    protected function getAbility(): string
    {
        return 'view';
    }
}
