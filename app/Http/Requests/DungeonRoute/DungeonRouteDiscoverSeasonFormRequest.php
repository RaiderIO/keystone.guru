<?php

namespace App\Http\Requests\DungeonRoute;

use App\Models\Season;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Override;

/**
 * A discover page of a season of the URL's game version, named by its index. A game version without seasons
 * redirects away, so it needs neither the season nor the right to see it.
 */
class DungeonRouteDiscoverSeasonFormRequest extends DungeonRouteDiscoverGameVersionFormRequest
{
    #[Override]
    public function authorize(): Response
    {
        if (!$this->getGameVersion()->has_seasons) {
            return Response::allow();
        }

        $season      = $this->getSeason();
        $gameVersion = parent::authorize();

        return $gameVersion->denied() ? $gameVersion : Gate::inspect('view', [Season::class, $season]);
    }

    public function getSeason(): Season
    {
        return once(fn(): Season => Season::query()
            ->where('expansion_id', $this->getGameVersion()->expansion_id)
            ->where('index', (string)$this->route('season'))
            ->firstOrFail()
            ->setRelation('expansion', $this->getGameVersion()->expansion));
    }
}
