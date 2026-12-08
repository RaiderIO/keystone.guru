<?php

namespace App\Models\Mapping;

/**
 * The faction a map object (enemy, enemy pack, enemy patrol, dungeon transport) is limited to. Not to be confused with
 * the Faction model, which is the faction a dungeon route is played as.
 */
enum MapObjectFaction: string
{
    case Any      = 'any';
    case Alliance = 'alliance';
    case Horde    = 'horde';
}
