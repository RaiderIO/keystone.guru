<?php

namespace App\Service\RaiderIO;

use App\Models\Mapping\MapFacadeStyle;
use App\Models\Season;
use App\Models\User;
use App\Service\RaiderIO\Dtos\CombatLogSegmentsResult;
use App\Service\RaiderIO\Dtos\HeatmapDataFilter;
use App\Service\RaiderIO\Dtos\HeatmapDataResponse\HeatmapDataResponse;
use App\Service\RaiderIO\Dtos\SearchAdvancedRunsFilter;
use App\Service\RaiderIO\Dtos\SearchAdvancedRunsResponse;
use App\Service\RaiderIO\Exceptions\InvalidApiResponseException;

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
}
