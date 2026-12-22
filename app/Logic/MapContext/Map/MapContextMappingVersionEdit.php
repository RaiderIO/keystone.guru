<?php

namespace App\Logic\MapContext\Map;

use App\Logic\MDT\Exception\InvalidMDTDungeonException;
use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Illuminate\Support\Collection;
use Override;

/**
 * Class MapContextMappingVersionEdit
 *
 * @author  Wouter
 *
 * @since   28/08/2023
 */
class MapContextMappingVersionEdit extends MapContextMappingVersion
{
    public function __construct(
        CacheServiceInterface                       $cacheService,
        CoordinatesServiceInterface                 $coordinatesService,
        private readonly DungeonRepositoryInterface $dungeonRepository,
        Dungeon                                     $dungeon,
        MappingVersion                              $mappingVersion,
        MapFacadeStyle                              $mapFacadeStyle,
    ) {
        parent::__construct($cacheService, $coordinatesService, $dungeon, $mappingVersion, $mapFacadeStyle);
    }

    public function getType(): string
    {
        return 'mappingVersionEdit';
    }

    public function getEchoChannelName(): string
    {
        return sprintf('%s-mapping-version-edit.%s', config('app.type'), $this->dungeon->getRouteKey());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getEnemies(): ?array
    {
        try {
            return $this->listEnemies(
                $this->cacheService,
                $this->coordinatesService,
                $this->mappingVersion,
                true,
                $this->mapFacadeStyle === MapFacadeStyle::Facade,
            ) ?? [];
        } catch (InvalidMDTDungeonException) {
            return $this->listEnemies($this->cacheService, $this->coordinatesService, $this->mappingVersion) ?? [];
        }
    }

    /**
     * @return array<int, mixed>
     */
    public function getVisibleFloors(): array
    {
        return $this->getEditableFloors()->toArray();
    }

    /**
     * The floors the editor can switch to. A facade-enabled mapping version is edited either on its facade floor
     * alone or on every other floor, never on both at once.
     *
     * @return Collection<int, Floor>
     */
    public function getEditableFloors(): Collection
    {
        $floors = $this->getAllFloors();

        if (!$this->mappingVersion->facade_enabled || !$floors->contains('facade', true)) {
            return $floors;
        }

        $useFacade = $this->mapFacadeStyle === MapFacadeStyle::Facade;

        return $floors->filter(static fn(Floor $floor) => (bool)$floor->facade === $useFacade)->values();
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(): array
    {
        return array_merge(parent::toArray(), [
            'dungeonSelectValues' => $this->dungeonRepository->getSelectValues()->all(),
            // Floor selects in the editor's popups may point at any floor, including the ones that cannot be shown
            'floors' => $this->getAllFloors()->toArray(),
        ]);
    }

    /**
     * @return Collection<int, Floor>
     */
    private function getAllFloors(): Collection
    {
        return $this->dungeon->floors
            ->sortBy([['display_order', 'asc'], ['index', 'asc']])
            ->values();
    }
}
