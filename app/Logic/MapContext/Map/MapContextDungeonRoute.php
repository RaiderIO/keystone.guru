<?php

namespace App\Logic\MapContext\Map;

use App\Logic\MapContext\MapContextDungeonRouteProperties;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\Mapping\MapFacadeStyle;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\KillZonePath\KillZonePathServiceInterface;
use Override;

/**
 * Class MapContextDungeonRoute
 *
 * @author  Wouter
 *
 * @since   06/08/2020
 */
class MapContextDungeonRoute extends MapContextBase
{
    public function __construct(
        CacheServiceInterface                         $cacheService,
        CoordinatesServiceInterface                   $coordinatesService,
        private readonly KillZonePathServiceInterface $killZonePathService,
        private readonly DungeonRoute                 $dungeonRoute,
        MapFacadeStyle                                $mapFacadeStyle,
        private readonly bool                         $followKillZonePathWalkGraph,
        private readonly bool                         $avoidKillZonePathAggro = false,
    ) {
        parent::__construct($cacheService, $coordinatesService, $dungeonRoute->dungeon, $dungeonRoute->getMappingVersionOrFail(), $mapFacadeStyle);
    }

    /**
     * @return array<int, mixed>
     */
    public function getVisibleFloors(): array
    {
        // The dungeon's floors are shared with the rest of the page: leave out whatever relations it loaded on them
        return $this->dungeonRoute->dungeon->getActiveFloorsForMapFacade(
            $this->dungeonRoute->getMappingVersionOrFail(),
            $this->mapFacadeStyle === MapFacadeStyle::Facade,
            true,
        )->map(static fn(Floor $floor): array => $floor->attributesToArray())->all();
    }

    public function getType(): string
    {
        return 'dungeonroute';
    }

    public function isTeeming(): bool
    {
        return $this->dungeonRoute->teeming;
    }

    public function getSeasonalIndex(): int
    {
        return $this->dungeonRoute->seasonal_index;
    }

    public function getEchoChannelName(): string
    {
        return sprintf('%s-route-edit.%s', config('app.type'), $this->dungeonRoute->public_key);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function getEnemies(): ?array
    {
        // Do not override the enemies
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(): array
    {
        return array_merge(parent::toArray(), new MapContextDungeonRouteProperties(
            $this->coordinatesService,
            $this->killZonePathService,
            $this->dungeonRoute,
            $this->mapFacadeStyle,
            $this->followKillZonePathWalkGraph,
            $this->avoidKillZonePathAggro,
        )->toArray());
    }
}
