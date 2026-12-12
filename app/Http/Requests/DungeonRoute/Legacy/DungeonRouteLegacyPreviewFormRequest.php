<?php

namespace App\Http\Requests\DungeonRoute\Legacy;

use App\Http\Requests\DungeonRoute\DungeonRouteBaseUrlFormRequest;

/**
 * Previews the route for the thumbnail renderer, through a legacy URL.
 */
class DungeonRouteLegacyPreviewFormRequest extends DungeonRouteBaseUrlFormRequest
{
    use AuthorizesLegacyDungeonRoute;

    protected function getAbility(): string
    {
        return 'preview';
    }

    /**
     * @return list<string>
     */
    protected function getAbilityArguments(): array
    {
        $secret = $this->input('secret');

        return [is_string($secret) ? $secret : ''];
    }
}
