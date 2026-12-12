<?php

namespace App\Http\Requests\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Override;

/**
 * Copies the bound route into the newest season its dungeon is in, which counts as a new route of the caller's.
 */
class AjaxDungeonRouteContinueInNewerSeasonFormRequest extends DungeonRouteAbilityFormRequest
{
    #[Override]
    public function authorize(): Response
    {
        $clone = $this->inspectDungeonRoute('clone');
        if ($clone->denied()) {
            return $clone;
        }

        return Gate::allows('create', DungeonRoute::class)
            ? Response::allow()
            : Response::deny(__('controller.dungeonroute.continue_in_newer_season.limit_reached'));
    }

    protected function getAbility(): string
    {
        return 'clone';
    }
}
