<?php

namespace App\Http\Requests\DungeonRoute;

use App\Http\Requests\Traits\AuthorizesDungeonRoute;
use Illuminate\Auth\Access\Response;
use Override;

/**
 * The page that shows the bound route.
 */
class DungeonRouteViewUrlFormRequest extends DungeonRouteBaseUrlFormRequest
{
    use AuthorizesDungeonRoute;

    #[Override]
    public function authorize(): Response
    {
        return $this->inspectDungeonRoute('view');
    }
}
