<?php

namespace App\Http\Requests\DungeonRoute\Legacy;

use App\Http\Requests\DungeonRoute\DungeonRouteBaseUrlFormRequest;

/**
 * Edits the route, through a legacy URL.
 */
class DungeonRouteLegacyEditFormRequest extends DungeonRouteBaseUrlFormRequest
{
    use AuthorizesLegacyDungeonRoute;

    protected function getAbility(): string
    {
        return 'edit';
    }
}
