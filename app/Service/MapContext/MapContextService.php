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
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\DungeonStart\DungeonStartNavigationServiceInterface;
use App\Service\DungeonTransport\DungeonTransportNavigationServiceInterface;
use App\Service\KillZonePath\KillZonePathServiceInterface;
use App\Service\LiveSession\LiveSessionStateServiceInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Collection;

readonly class MapContextService implements MapContextServiceInterface
{
    public function __construct(
        private CacheServiceInterface                      $cacheService,
        private CoordinatesServiceInterface                $coordinatesService,
        private DungeonRepositoryInterface                 $dungeonRepository,
        private DungeonStartNavigationServiceInterface     $dungeonStartNavigationService,
        private DungeonTransportNavigationServiceInterface $dungeonTransportNavigationService,
        private KillZonePathServiceInterface               $killZonePathService,
        private LiveSessionStateServiceInterface           $liveSessionStateService,
        private SeasonServiceInterface                     $seasonService,
        private SeasonAffixGroupServiceInterface           $seasonAffixGroupService,
    ) {
    }

    public function createMapContextMappingVersionData(
        Dungeon        $dungeon,
        MappingVersion $mappingVersion,
        MapFacadeStyle $mapFacadeStyle,
    ): MapContextMappingVersionData {
        return new MapContextMappingVersionData(
            $this->cacheService,
            $this->coordinatesService,
            $dungeon,
            $mappingVersion,
            $mapFacadeStyle,
        );
    }

    public function createMapContextDungeonData(Dungeon $dungeon, string $locale): MapContextDungeonData
    {
        return new MapContextDungeonData(
            $this->cacheService,
            $this->coordinatesService,
            $dungeon,
            $locale,
        );
    }

    public function createMapContextStaticData(
        string $locale,
    ): MapContextStaticData {
        return new MapContextStaticData(
            $this->cacheService,
            $locale,
        );
    }

    public function createMapContextDungeonRoute(
        DungeonRoute   $dungeonRoute,
        MapFacadeStyle $mapFacadeStyle,
        bool           $followKillZonePathWalkGraph,
        bool           $avoidKillZonePathAggro = false,
    ): MapContextDungeonRoute {
        return new MapContextDungeonRoute(
            $this->cacheService,
            $this->coordinatesService,
            $this->killZonePathService,
            $dungeonRoute,
            $mapFacadeStyle,
            $followKillZonePathWalkGraph,
            $avoidKillZonePathAggro,
        );
    }

    public function createMapContextLiveSession(
        LiveSession    $liveSession,
        bool           $mayMarkOverpulls,
        MapFacadeStyle $mapFacadeStyle,
        bool           $followKillZonePathWalkGraph,
        bool           $avoidKillZonePathAggro = false,
    ): MapContextLiveSession {
        return new MapContextLiveSession(
            $this->cacheService,
            $this->coordinatesService,
            $this->killZonePathService,
            $this->liveSessionStateService,
            $liveSession,
            $mayMarkOverpulls,
            $mapFacadeStyle,
            $followKillZonePathWalkGraph,
            $avoidKillZonePathAggro,
        );
    }

    public function createMapContextDungeonRouteSearch(
        Dungeon          $dungeon,
        MappingVersion   $mappingVersion,
        MapFacadeStyle   $mapFacadeStyle,
        GameServerRegion $region,
    ): MapContextDungeonRouteSearch {
        return new MapContextDungeonRouteSearch(
            $this->cacheService,
            $this->coordinatesService,
            $this->seasonService,
            $this->seasonAffixGroupService,
            $this->dungeonStartNavigationService,
            $this->dungeonTransportNavigationService,
            $dungeon,
            $mappingVersion,
            $mapFacadeStyle,
            $region,
        );
    }

    public function createMapContextDungeonRouteCompare(
        Dungeon          $dungeon,
        MappingVersion   $mappingVersion,
        Collection       $dungeonRoutes,
        MapFacadeStyle   $mapFacadeStyle,
        GameServerRegion $region,
        bool             $followKillZonePathWalkGraph,
    ): MapContextDungeonRouteCompare {
        return new MapContextDungeonRouteCompare(
            $this->cacheService,
            $this->coordinatesService,
            $this->seasonService,
            $this->seasonAffixGroupService,
            $this->dungeonStartNavigationService,
            $this->dungeonTransportNavigationService,
            $this->killZonePathService,
            $dungeon,
            $mappingVersion,
            $dungeonRoutes,
            $mapFacadeStyle,
            $region,
            $followKillZonePathWalkGraph,
        );
    }

    public function createMapContextDungeonExplore(
        Dungeon          $dungeon,
        MappingVersion   $mappingVersion,
        MapFacadeStyle   $mapFacadeStyle,
        GameServerRegion $region,
        ?GameVersion     $navigationGameVersion = null,
        ?int             $focusedDungeonTransportId = null,
        ?Season          $season = null,
    ): MapContextDungeonExplore {
        return new MapContextDungeonExplore(
            $this->cacheService,
            $this->coordinatesService,
            $this->seasonService,
            $this->seasonAffixGroupService,
            $this->dungeonStartNavigationService,
            $this->dungeonTransportNavigationService,
            $dungeon,
            $mappingVersion,
            $mapFacadeStyle,
            $region,
            $navigationGameVersion,
            $focusedDungeonTransportId,
            $season,
        );
    }

    public function createMapContextMappingVersionEdit(
        Dungeon        $dungeon,
        MappingVersion $mappingVersion,
        MapFacadeStyle $mapFacadeStyle = MapFacadeStyle::SplitFloors,
    ): MapContextMappingVersionEdit {
        return new MapContextMappingVersionEdit(
            $this->cacheService,
            $this->coordinatesService,
            $this->dungeonRepository,
            $dungeon,
            $mappingVersion,
            $mapFacadeStyle,
        );
    }
}
