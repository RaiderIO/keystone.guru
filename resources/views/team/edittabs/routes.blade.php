<?php

use App\Http\Requests\Team\TeamAddRoutesFormRequest;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteCollection;
use App\Models\GameVersion\GameVersion;
use App\Models\Team;
use App\Service\Team\Dtos\TeamOverview;
use Illuminate\Support\Collection;

/**
 * @var Team              $team
 * @var bool              $hasRoutes
 * @var bool              $userCanAddRoute
 * @var bool              $userCanManageAssignedRoutes
 * @var TeamOverview|null $teamOverview
 * @var string            $inlineId
 * @var string            $runSheetInlineId
 * @var string            $overviewInlineId
 * @var string            $routePickerId
 * @var GameVersion       $currentUserGameVersion
 * @var Collection<int, DungeonRouteCollection> $dungeonRouteCollections
 * @var array{dungeonRoutes: Collection<int, Collection<int, DungeonRoute>>, coveredDungeonCounts: Collection<int, int>} $dungeonRouteCollectionTileContents
 */
?>
@include('common.general.inline', ['path' => 'team/edittabs/runsheet', 'id' => $runSheetInlineId, 'options' => [
    'dependenciesById' => [$overviewInlineId],
    'runSheetUrl' => route('ajax.team.runsheet', ['team' => $team->public_key]),
    'overviewInlineId' => $overviewInlineId,
    'tabSelector' => '#routes_tab',
    'rootSelector' => '#team_run_sheet',
    'contentSelector' => '.team_run_sheet_content',
    'lineupSelector' => '.team_overview_choice',
    'rowSelector' => '.key_level_coverage_row',
    'gapSelector' => 'button.key_level_coverage_gap',
    'toggleSelector' => 'button.key_level_coverage_toggle',
    'routesSelector' => '.key_level_coverage_routes',
    'routesHeadingSelector' => '.team_run_sheet_routes_heading',
    'addRoutesSelector' => '.team_overview_add_routes',
    'headerAddRoutesSelector' => '#add_route_btn',
    'assignSelector' => '.team_overview_assign',
    'continueSelector' => '.team_overview_continue',
]])

<div class="tab-pane fade" id="routes" role="tabpanel" aria-labelledby="routes_tab">
    <div id="team_run_sheet" class="team_run_sheet" aria-busy="false">
        @include('team.runsheet.content', [
            'team' => $team,
            'teamOverview' => $teamOverview,
            'userCanAddRoute' => $userCanAddRoute,
            'userCanManageAssignedRoutes' => $userCanManageAssignedRoutes,
        ])
    </div>

    @include('team.edittabs.collections', [
        'dungeonRouteCollections' => $dungeonRouteCollections,
        'dungeonRouteCollectionTileContents' => $dungeonRouteCollectionTileContents,
    ])

    <section id="team_no_routes" class="team_overview_empty" @if($hasRoutes) hidden @endif>
        <h2 class="h4">{{ __('view_team.overview.no_routes') }}</h2>
        <p>{{ __($userCanAddRoute ? 'view_team.edittabs.routes.empty' : 'view_team.edittabs.routes.empty_member') }}</p>
        @if($userCanAddRoute)
            <button type="button" class="btn btn-accent team_routes_add_first">
                <i class="fas fa-plus" aria-hidden="true"></i> {{ __('view_team.edittabs.routes.add_route') }}
            </button>
        @endif
    </section>

    <div id="team_all_routes" @if(!$hasRoutes) hidden @endif>
        <h2 class="h4">{{ __('view_team.runsheet.all_routes') }}</h2>
        @include('common.dungeonroute.table', ['inlineId' => $inlineId, 'view' => 'team', 'team' => $team])
    </div>
</div>

@if($userCanAddRoute)
    @include('common.dungeonroute.picker', [
        'id' => $routePickerId,
        'title' => sprintf(__('view_team.edittabs.routes.picker_title'), $team->name),
        'sourceScope' => 'mine_without_team',
        'sourceTeam' => $team,
        'lockedGameVersion' => $currentUserGameVersion,
        'max' => TeamAddRoutesFormRequest::MAX_ROUTES_PER_REQUEST,
        'actionUrl' => route('ajax.team.route.create.bulk', ['team' => $team->public_key]),
        'openButtonSelector' => '#add_route_btn, .team_routes_add_first',
    ])
@endif
