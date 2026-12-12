<?php

namespace App\Http\Requests\DungeonRoute\Legacy;

use App\Http\Requests\DungeonRoute\DungeonRouteBaseUrlFormRequest;

/**
 * Clones the route, through a legacy URL.
 */
class DungeonRouteLegacyCloneFormRequest extends DungeonRouteBaseUrlFormRequest
{
    use AuthorizesLegacyDungeonRoute;

    protected function getAbility(): string
    {
        return 'clone';
    }
}
