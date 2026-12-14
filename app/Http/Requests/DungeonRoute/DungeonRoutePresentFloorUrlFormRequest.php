<?php

namespace App\Http\Requests\DungeonRoute;

use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Override;

/**
 * One floor of the present page, which plays back the run the route was generated from.
 */
class DungeonRoutePresentFloorUrlFormRequest extends DungeonRoutePresentUrlFormRequest
{
    #[Override]
    public function authorize(): Response
    {
        $present = parent::authorize();
        if ($present->denied()) {
            return $present;
        }

        // The present controls need the run itself, never its ~100KB raw request body
        $dungeonRoute = $this->getBoundDungeonRoute();
        $dungeonRoute->load(['challengeModeRun' => static fn(HasOne $query) => $query->without('challengeModeRunData')]);

        return $dungeonRoute->challengeModeRun === null
            ? Response::deny('Route not generated from API!')
            : Response::allow();
    }
}
