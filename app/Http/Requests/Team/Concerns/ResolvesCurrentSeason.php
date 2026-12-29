<?php

namespace App\Http\Requests\Team\Concerns;

use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The season of the team page: the current one in the user's region.
 *
 * @mixin FormRequest
 */
trait ResolvesCurrentSeason
{
    public function getSeason(): ?Season
    {
        return once(fn(): ?Season => app(SeasonServiceInterface::class)
            ->getCurrentSeason(GameServerRegion::getUserOrDefaultRegion($this->user())));
    }
}
