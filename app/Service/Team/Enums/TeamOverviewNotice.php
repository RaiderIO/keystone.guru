<?php

namespace App\Service\Team\Enums;

/**
 * Why the overview shows something else than its address asks for.
 */
enum TeamOverviewNotice: string
{
    case LineupGone         = 'lineup_gone';
    case DungeonNotInSeason = 'dungeon_not_in_season';
    case LevelNotInSeason   = 'level_not_in_season';
}
