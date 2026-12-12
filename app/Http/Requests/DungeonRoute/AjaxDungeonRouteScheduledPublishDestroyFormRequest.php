<?php

namespace App\Http\Requests\DungeonRoute;

/**
 * Cancels the bound route's scheduled publish.
 */
class AjaxDungeonRouteScheduledPublishDestroyFormRequest extends DungeonRouteAbilityFormRequest
{
    protected function getAbility(): string
    {
        return 'cancel-scheduled-publish';
    }
}
