<?php

use App\Logic\Structs\KeyLevelRange;
use App\Service\DungeonRoute\DungeonRouteEnemyForcesPageResolver;
use App\Service\DungeonRoute\DungeonRouteKillZoneServiceInterface;
use App\Service\Team\Dtos\TeamOverview;

/**
 * What an open row of the run sheet shows.
 *
 * @var TeamOverview       $teamOverview
 * @var bool               $userCanAddRoute
 * @var bool               $userCanManageAssignedRoutes
 * @var KeyLevelRange|null $wantedLevels
 */
$dungeonName = __($teamOverview->dungeon->name);
?>
@if($teamOverview->dungeonRoutes->isEmpty())
    <div class="team_run_sheet_empty">
        <h4 class="h6 team_run_sheet_routes_heading" tabindex="-1">{{ __('view_team.overview.no_dungeon_routes', ['dungeon' => $dungeonName]) }}</h4>
        <p>{{ __($userCanAddRoute ? 'view_team.overview.no_dungeon_routes_collaborator' : 'view_team.overview.no_dungeon_routes_member') }}</p>
        @if($userCanAddRoute)
            <button type="button" class="btn btn-accent btn-sm team_overview_add_routes">
                <i class="fas fa-plus" aria-hidden="true"></i> {{ __('view_team.edittabs.routes.add_route') }}
            </button>
        @endif
    </div>
@else
    @if($wantedLevels !== null)
        <h4 class="h6 team_run_sheet_routes_heading" tabindex="-1">
            {{ __('view_team.runsheet.choose_route', ['dungeon' => $dungeonName, 'levels' => $wantedLevels->getLabel()]) }}
        </h4>
    @endif
    <div class="dungeonroute_leaderboard team_overview_routes">
        @include('team.overview.routelist', [
            'teamOverview' => $teamOverview,
            // One query for the pulls of every row together
            'pullForcesResolver' => new DungeonRouteEnemyForcesPageResolver(
                app(DungeonRouteKillZoneServiceInterface::class),
                $teamOverview->dungeonRoutes,
            ),
            'userCanManageAssignedRoutes' => $userCanManageAssignedRoutes,
            'idPrefix' => 'team_run_sheet',
            'wantedLevels' => $wantedLevels,
        ])
    </div>
@endif
