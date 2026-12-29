<?php

use App\Models\Team;
use App\Service\Team\Dtos\TeamOverview;

/**
 * Rendered with the page, and again by itself for every choice made on it.
 *
 * @var Team              $team
 * @var TeamOverview|null $teamOverview Null when there is no season to choose a dungeon from
 * @var bool              $userCanAddRoute
 * @var bool              $userCanManageAssignedRoutes
 */
?>
@if($teamOverview === null)
    <div class="team_overview_content team_overview_empty">
        <h2 class="h4">{{ __('view_team.overview.no_season') }}</h2>
        <p class="mb-0">{{ __('view_team.overview.no_season_description') }}</p>
    </div>
@elseif($teamOverview->getTeamDungeonRouteCount() === 0)
    @include('team.overview.nextsteps', [
        'team' => $team,
        'userCanAddRoute' => $userCanAddRoute,
        'userCanManageAssignedRoutes' => $userCanManageAssignedRoutes,
    ])
@else
    @include('team.overview.picker', [
        'team' => $team,
        'teamOverview' => $teamOverview,
        'userCanAddRoute' => $userCanAddRoute,
        'userCanManageAssignedRoutes' => $userCanManageAssignedRoutes,
    ])
@endif
