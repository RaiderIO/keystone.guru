<?php

namespace App\Logic\MapContext\Map;

use App\Models\Dungeon;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MapObjectFaction;
use App\Models\Mapping\MappingVersion;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Override;

/**
 * Class MapContextMappingVersion
 *
 * @author  Wouter
 *
 * @since   06/08/2020
 */
abstract class MapContextMappingVersion extends MapContextBase
{
    public function __construct(
        CacheServiceInterface       $cacheService,
        CoordinatesServiceInterface $coordinatesService,
        Dungeon                     $dungeon,
        MappingVersion              $mappingVersion,
        MapFacadeStyle              $mapFacadeStyle,
    ) {
        parent::__construct($cacheService, $coordinatesService, $dungeon, $mappingVersion, $mapFacadeStyle);
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(): array
    {
        return array_merge(parent::toArray(), [
            'teeming'       => true,
            'seasonalIndex' => -1,
            'faction'       => MapObjectFaction::Any->value,
        ]);
    }
}
