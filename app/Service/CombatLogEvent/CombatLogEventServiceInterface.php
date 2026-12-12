<?php

namespace App\Service\CombatLogEvent;

use App\Models\CombatLog\CombatLogEvent;
use App\Models\CombatLog\CombatLogEventEventType;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Season;
use App\Service\CombatLogEvent\Dtos\CombatLogEventFilter;
use App\Service\CombatLogEvent\Dtos\CombatLogEventGridAggregationResult;
use App\Service\CombatLogEvent\Dtos\CombatLogEventSearchResult;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

interface CombatLogEventServiceInterface
{
    public function getCombatLogEvents(CombatLogEventFilter $filters, MapFacadeStyle $mapFacadeStyle): CombatLogEventSearchResult;

    public function getGridAggregation(CombatLogEventFilter $filters, MapFacadeStyle $mapFacadeStyle): ?CombatLogEventGridAggregationResult;

    public function getRunCount(CombatLogEventFilter $filters): int;

    /**
     * @return Collection<int, int>
     */
    public function getRunCountPerDungeon(): Collection;

    public function getAvailableDateRange(CombatLogEventFilter $filters): ?CarbonPeriod;

    /**
     * @param  GameServerRegion                $region The region whose weekly reset the season's start period is counted from.
     * @return Collection<int, CombatLogEvent>
     */
    public function generateCombatLogEvents(
        Season                  $season,
        GameServerRegion        $region,
        CombatLogEventEventType $type,
        int                     $runCount = 1,
        int                     $eventsPerRun = 5,
        ?Dungeon                $dungeon = null,
    ): Collection;
}
