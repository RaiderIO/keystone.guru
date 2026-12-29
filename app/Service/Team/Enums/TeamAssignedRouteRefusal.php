<?php

namespace App\Service\Team\Enums;

/**
 * Why a team cannot assign a route.
 */
enum TeamAssignedRouteRefusal: string
{
    case RouteNotInTeam = 'route_not_in_team';

    case RouteNotOpenToTeam = 'route_not_open_to_team';

    case DungeonNotInSeason = 'dungeon_not_in_season';

    case LineupNotInTeam = 'lineup_not_in_team';

    case LevelsNotInSeason = 'levels_not_in_season';

    public function getMessage(): string
    {
        return __(sprintf('validation.custom.team_assigned_route.%s', $this->value));
    }
}
