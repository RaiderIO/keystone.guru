<?php

namespace App\Http\Requests\DungeonRoute;

use App\Models\DungeonRoute\DungeonRouteCollection;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Override;

/**
 * Saves the bound collection; creating one shares the rules but has no collection to authorize against.
 */
class DungeonRouteCollectionUpdateFormRequest extends DungeonRouteCollectionFormRequest
{
    #[Override]
    public function authorize(): Response
    {
        /** @var DungeonRouteCollection $dungeonRouteCollection */
        $dungeonRouteCollection = $this->route('dungeonRouteCollection');

        return Gate::inspect('edit', $dungeonRouteCollection);
    }
}
