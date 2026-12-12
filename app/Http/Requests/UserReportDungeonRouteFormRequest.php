<?php

namespace App\Http\Requests;

use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Support\Facades\Gate;
use Override;

/**
 * A user reports a route they can see.
 */
class UserReportDungeonRouteFormRequest extends UserReportFormRequest
{
    #[Override]
    public function authorize(): bool
    {
        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = $this->route('dungeonroute');

        return parent::authorize() && Gate::forUser($this->user())->allows('view', $dungeonRoute);
    }
}
