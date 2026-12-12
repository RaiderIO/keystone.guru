<?php

namespace App\Http\Requests\DungeonRoute;

/**
 * Migrates the bound route to a seasonal affix type named in the URL.
 */
class AjaxDungeonRouteMigrateToSeasonalTypeFormRequest extends DungeonRouteAbilityFormRequest
{
    protected function getAbility(): string
    {
        return 'migrate';
    }
}
