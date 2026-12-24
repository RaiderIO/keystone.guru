<?php

namespace App\Service\MapContext;

use App\Logic\MapContext\Map\MapContextDungeonExplore;
use App\Logic\MapContext\Map\MapContextDungeonRoute;
use App\Logic\MapContext\Map\MapContextDungeonRouteCompare;
use App\Logic\MapContext\Map\MapContextDungeonRouteSearch;
use App\Logic\MapContext\Map\MapContextLiveSession;
use App\Logic\MapContext\Map\MapContextMappingVersionEdit;
use App\Logic\MapContext\MapContextDungeonData;
use App\Logic\MapContext\MapContextMappingVersionData;
use App\Logic\MapContext\MapContextStaticData;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\LiveSession\LiveSession;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Models\Season;
use App\Service\KillZonePath\KillZonePathServiceInterface;
use Illuminate\Support\Collection;

interface MapContextServiceInterface
{
    public function createMapContextStaticData(
        string $locale,
    ): MapContextStaticData;

    public function createMapContextMappingVersionData(
        Dungeon        $dungeon,
        MappingVersion $mappingVersion,
        MapFacadeStyle $mapFacadeStyle,
    ): MapContextMappingVersionData;

    public function createMapContextDungeonData(
        Dungeon $dungeon,
        string  $locale,
    ): MapContextDungeonData;

    /**
     * @param bool $followKillZonePathWalkGraph see {@see KillZonePathServiceInterface::calculateForRoute()}
     * @param bool $avoidKillZonePathAggro      see {@see KillZonePathServiceInterface::calculateForRoute()}
     */
    public function createMapContextDungeonRoute(
        DungeonRoute   $dungeonRoute,
        MapFacadeStyle $mapFacadeStyle,
        bool           $followKillZonePathWalkGraph,
        bool           $avoidKillZonePathAggro = false,
    ): MapContextDungeonRoute;

    /**
     * @param bool $mayMarkOverpulls            Whether the viewer gets the controls to mark enemies as overpulled
     * @param bool $followKillZonePathWalkGraph see {@see KillZonePathServiceInterface::calculateForRoute()}
     * @param bool $avoidKillZonePathAggro      see {@see KillZonePathServiceInterface::calculateForRoute()}
     */
    public function createMapContextLiveSession(
        LiveSession    $liveSession,
        bool           $mayMarkOverpulls,
        MapFacadeStyle $mapFacadeStyle,
        bool           $followKillZonePathWalkGraph,
        bool           $avoidKillZonePathAggro = false,
    ): MapContextLiveSession;

    public function createMapContextDungeonRouteSearch(
        Dungeon          $dungeon,
        MappingVersion   $mappingVersion,
        MapFacadeStyle   $mapFacadeStyle,
        GameServerRegion $region,
    ): MapContextDungeonRouteSearch;

    /**
     * @param Collection<int, DungeonRoute> $dungeonRoutes               All on the given dungeon and mapping version, in
     *                                                                   the order to draw them in
     * @param bool                          $followKillZonePathWalkGraph see {@see KillZonePathServiceInterface::calculateForRoute()}
     */
    public function createMapContextDungeonRouteCompare(
        Dungeon          $dungeon,
        MappingVersion   $mappingVersion,
        Collection       $dungeonRoutes,
        MapFacadeStyle   $mapFacadeStyle,
        GameServerRegion $region,
        bool             $followKillZonePathWalkGraph,
    ): MapContextDungeonRouteCompare;

    /**
     * @param GameVersion|null $navigationGameVersion     The game version being viewed, to make dungeon starts and
     *                                                    transports navigate between dungeons; null leaves them inert.
     * @param int|null         $focusedDungeonTransportId The transport to centre the map on once it has loaded.
     * @param Season|null      $season                    The season being viewed; null for the one the dungeon is in now.
     */
    public function createMapContextDungeonExplore(
        Dungeon          $dungeon,
        MappingVersion   $mappingVersion,
        MapFacadeStyle   $mapFacadeStyle,
        GameServerRegion $region,
        ?GameVersion     $navigationGameVersion = null,
        ?int             $focusedDungeonTransportId = null,
        ?Season          $season = null,
    ): MapContextDungeonExplore;

    public function createMapContextMappingVersionEdit(
        Dungeon        $dungeon,
        MappingVersion $mappingVersion,
        MapFacadeStyle $mapFacadeStyle = MapFacadeStyle::SplitFloors,
    ): MapContextMappingVersionEdit;
}
