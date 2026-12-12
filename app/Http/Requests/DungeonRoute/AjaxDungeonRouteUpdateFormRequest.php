<?php

namespace App\Http\Requests\DungeonRoute;

use App\Http\Requests\Traits\AuthorizesDungeonRoute;
use Illuminate\Auth\Access\Response;
use Override;

/**
 * Saves the settings of the bound route. The parent's rules are shared with the MCP tool, which has no bound route.
 */
class AjaxDungeonRouteUpdateFormRequest extends AjaxDungeonRouteSubmitFormRequest
{
    use AuthorizesDungeonRoute;

    #[Override]
    public function authorize(): Response
    {
        return $this->inspectDungeonRoute('edit');
    }
}
