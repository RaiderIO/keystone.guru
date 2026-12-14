<?php

namespace App\Http\Requests\DungeonRoute;

use App\Models\Dungeon;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Override;

/**
 * A discover page of the dungeon in the URL, within the URL's game version.
 */
class DungeonRouteDiscoverDungeonFormRequest extends DungeonRouteDiscoverGameVersionFormRequest
{
    #[Override]
    public function authorize(): Response
    {
        $gameVersion = parent::authorize();

        return $gameVersion->denied() ? $gameVersion : Gate::inspect('view', $this->getDungeon());
    }

    public function getDungeon(): Dungeon
    {
        /** @var Dungeon */
        return $this->route('dungeon');
    }
}
