<?php

namespace App\Logic\MapContext\Map;

use App\Logic\MapContext\MapContextDungeonRouteProperties;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\DungeonStart\DungeonStartNavigationServiceInterface;
use App\Service\DungeonTransport\DungeonTransportNavigationServiceInterface;
use App\Service\KillZonePath\KillZonePathServiceInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Collection;
use Override;

/**
 * A read-only map of one dungeon and mapping version that carries several routes, so they can be drawn over it
 * together without fetching each of them.
 */
class MapContextDungeonRouteCompare extends MapContextDungeonExplore
{
    /**
     * @param Collection<int, DungeonRoute> $dungeonRoutes All on the given dungeon and mapping version, in the order to
     *                                                     draw them in
     */
    public function __construct(
        CacheServiceInterface                         $cacheService,
        CoordinatesServiceInterface                   $coordinatesService,
        SeasonServiceInterface                        $seasonService,
        SeasonAffixGroupServiceInterface              $seasonAffixGroupService,
        DungeonStartNavigationServiceInterface        $dungeonStartNavigationService,
        DungeonTransportNavigationServiceInterface    $dungeonTransportNavigationService,
        private readonly KillZonePathServiceInterface $killZonePathService,
        Dungeon                                       $dungeon,
        MappingVersion                                $mappingVersion,
        private readonly Collection                   $dungeonRoutes,
        MapFacadeStyle                                $mapFacadeStyle,
        GameServerRegion                              $region,
        private readonly bool                         $followKillZonePathWalkGraph,
    ) {
        parent::__construct(
            $cacheService,
            $coordinatesService,
            $seasonService,
            $seasonAffixGroupService,
            $dungeonStartNavigationService,
            $dungeonTransportNavigationService,
            $dungeon,
            $mappingVersion,
            $mapFacadeStyle,
            $region,
        );
    }

    #[Override]
    public function getType(): string
    {
        return 'dungeonRouteCompare';
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(): array
    {
        return array_merge(parent::toArray(), [
            'dungeonRoutes' => $this->dungeonRoutes
                ->map(fn(DungeonRoute $dungeonRoute) => new MapContextDungeonRouteProperties(
                    $this->coordinatesService,
                    $this->killZonePathService,
                    $dungeonRoute,
                    $this->mapFacadeStyle,
                    $this->followKillZonePathWalkGraph,
                )->toArray())
                ->values()
                ->all(),
        ]);
    }
}
