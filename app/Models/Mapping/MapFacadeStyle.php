<?php

namespace App\Models\Mapping;

/**
 * How a dungeon's floors are shown on the map: each floor on its own, or merged onto the dungeon's facade floor.
 * Stored in users.map_facade_style and the map_facade_style cookie, and passed as the mapFacadeStyle embed parameter.
 */
enum MapFacadeStyle: string
{
    case SplitFloors = 'split_floors';
    case Facade      = 'facade';
}
