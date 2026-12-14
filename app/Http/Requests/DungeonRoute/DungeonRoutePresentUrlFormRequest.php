<?php

namespace App\Http\Requests\DungeonRoute;

use App\Http\Requests\Traits\AuthorizesDungeonRoute;
use Illuminate\Auth\Access\Response;
use Override;

/**
 * The page that presents the bound route's run.
 */
class DungeonRoutePresentUrlFormRequest extends DungeonRouteBaseUrlFormRequest
{
    use AuthorizesDungeonRoute;

    #[Override]
    public function authorize(): Response
    {
        return $this->inspectDungeonRoute('present');
    }
}
