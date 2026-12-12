<?php

namespace App\Http\Requests\DungeonRoute;

use Illuminate\Auth\Access\Response;
use Override;

/**
 * Rates the bound route, or takes the caller's rating back: only a route the caller may see and did not author.
 */
class AjaxDungeonRouteRateFormRequest extends DungeonRouteAbilityFormRequest
{
    #[Override]
    public function authorize(): Response
    {
        $view = $this->inspectDungeonRoute('view');

        return $view->denied() ? $view : $this->inspectDungeonRoute('rate');
    }

    protected function getAbility(): string
    {
        return 'rate';
    }
}
