<?php

namespace App\Service\RaiderIO;

use App\Models\Season;
use App\Models\User;
use App\Service\RaiderIO\Dtos\CombatLogSegmentsResponse;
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
    public function getHeatmapData(HeatmapDataFilter $heatmapDataFilter, ?User $user = null): HeatmapDataResponse;

    public function searchAdvancedRuns(SearchAdvancedRunsFilter $filter): SearchAdvancedRunsResponse;

    /**
     * Returns null if the API returns an invalid response.
     *
     * @param ?string $seasonSlug Raider.IO season slug to look the run up in instead of the season's own, e.g. `season-mn-2-ptr`.
     */
    public function getCombatLogSegmentsForRun(Season $season, int $runId, ?string $seasonSlug = null): ?CombatLogSegmentsResponse;
}
