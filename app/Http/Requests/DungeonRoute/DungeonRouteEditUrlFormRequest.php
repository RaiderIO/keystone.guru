<?php

namespace App\Http\Requests\DungeonRoute;

use App\Http\Requests\Traits\AuthorizesDungeonRoute;
use Illuminate\Auth\Access\Response;
use Override;

/**
 * The page that edits the bound route.
 */
class DungeonRouteEditUrlFormRequest extends DungeonRouteBaseUrlFormRequest
{
    use AuthorizesDungeonRoute;

    #[Override]
    public function authorize(): Response
    {
        return $this->inspectDungeonRoute('edit');
    }
}
