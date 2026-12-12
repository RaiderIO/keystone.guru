<?php

namespace App\Http\Requests\DungeonRoute\Legacy;

use App\Http\Requests\DungeonRoute\DungeonRouteEmbedUrlFormRequest;

/**
 * Embeds the route, through a legacy URL.
 */
class DungeonRouteLegacyEmbedFormRequest extends DungeonRouteEmbedUrlFormRequest
{
    use AuthorizesLegacyDungeonRoute;

    protected function getAbility(): string
    {
        return 'embed';
    }
}
