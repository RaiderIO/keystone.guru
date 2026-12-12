<?php

namespace App\Http\Requests\DungeonRoute\Legacy;

use App\Http\Requests\DungeonRoute\DungeonRouteBaseUrlFormRequest;

/**
 * Views the route through a legacy URL. Claiming it through one needs no more: the claim page it redirects to
 * checks the claim itself.
 */
class DungeonRouteLegacyViewFormRequest extends DungeonRouteBaseUrlFormRequest
{
    use AuthorizesLegacyDungeonRoute;

    protected function getAbility(): string
    {
        return 'view';
    }
}
