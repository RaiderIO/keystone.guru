<?php

namespace App\Service\RaiderIO;

use App\Models\Mapping\MapFacadeStyle;
use App\Models\Season;
use App\Models\User;
use App\Models\UserCharacter;
use App\Service\RaiderIO\Dtos\CharacterTimedRunsResult;
use App\Service\RaiderIO\Dtos\CombatLogSegmentsResult;
use App\Service\RaiderIO\Dtos\HeatmapDataFilter;
use App\Service\RaiderIO\Dtos\HeatmapDataResponse\HeatmapDataResponse;
use App\Service\RaiderIO\Dtos\SearchAdvancedRunsFilter;
use App\Service\RaiderIO\Dtos\SearchAdvancedRunsResponse;
use App\Service\RaiderIO\Exceptions\InvalidApiResponseException;
use Illuminate\Support\Collection;

interface RaiderIOApiServiceInterface
{
    /**
     * @throws InvalidApiResponseException
     */
    public function getHeatmapData(HeatmapDataFilter $heatmapDataFilter, MapFacadeStyle $mapFacadeStyle, ?User $user = null): HeatmapDataResponse;

    public function searchAdvancedRuns(SearchAdvancedRunsFilter $filter): SearchAdvancedRunsResponse;

    /**
     * Never null: a run without usable segments comes back with the reason there are none.
     *
     * @param ?string $seasonSlug Raider.IO season slug to look the run up in instead of the season's own, e.g. `season-mn-2-ptr`.
     */
    public function getCombatLogSegmentsForRun(Season $season, int $runId, ?string $seasonSlug = null): CombatLogSegmentsResult;

    /**
     * The runs that a character completed within the time limit in one season: its best of every dungeon, and those among
     * its ten highest. Also the character's Mythic+ score in each of $scoreSeasons, in the same request.
     *
     * Never throws: a failure is in the result. The character is looked up by name, so it can be another one than ours.
     *
     * Raider.IO does not say which season a run is of. The best runs are of the season asked for, by its own dates, which
     * can differ from ours. The ten highest are always of the season it calls the current one, and so is everything when it
     * does not know the season asked for. The caller has to look at when a run was completed.
     *
     * @param Collection<int, Season> $scoreSeasons
     */
    public function getCharacterTimedRuns(UserCharacter $userCharacter, Season $season, Collection $scoreSeasons): CharacterTimedRunsResult;
}
