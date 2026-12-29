<?php

use App\Models\Team;
use App\Service\Team\Dtos\TeamOverview;

/**
 * Rendered with the page, and again by itself for every choice made on it.
 *
 * @var Team              $team
 * @var TeamOverview|null $teamOverview Null when there is no season to choose a dungeon from
 * @var bool              $userCanAddRoute
 * @var bool              $userCanManageAgreedRoutes
 */
?>
@if($teamOverview === null)
    <div class="team_overview_content team_overview_empty">
        <h2 class="h4">{{ __('view_team.overview.no_season') }}</h2>
        <p class="mb-0">{{ __('view_team.overview.no_season_description') }}</p>
    </div>
@elseif($teamOverview->getTeamDungeonRouteCount() === 0)
    <div class="team_overview_content team_overview_empty">
        <h2 class="h4">{{ __('view_team.overview.no_routes') }}</h2>
        @if($userCanAddRoute)
            <p>{{ __($userCanManageAgreedRoutes ? 'view_team.overview.no_routes_moderator' : 'view_team.overview.no_routes_collaborator') }}</p>
            <button type="button" class="btn btn-accent team_overview_add_routes">
                <i class="fas fa-plus" aria-hidden="true"></i> {{ __('view_team.edittabs.routes.add_route') }}
            </button>
        @else
            <p class="mb-0">{{ __('view_team.overview.no_routes_member') }}</p>
        @endif
    </div>
@else
    @include('team.overview.picker', [
        'team' => $team,
        'teamOverview' => $teamOverview,
        'userCanAddRoute' => $userCanAddRoute,
        'userCanManageAgreedRoutes' => $userCanManageAgreedRoutes,
    ])
@endif
