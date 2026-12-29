<?php

use App\Http\Requests\Team\TeamAddRoutesFormRequest;
use App\Models\GameVersion\GameVersion;
use App\Models\Team;
use App\Service\Team\Dtos\TeamOverview;

/**
 * @var Team              $team
 * @var bool              $userCanAddRoute
 * @var bool              $userCanManageAgreedRoutes
 * @var TeamOverview|null $teamOverview
 * @var string            $inlineId
 * @var string            $runSheetInlineId
 * @var string            $overviewInlineId
 * @var string            $routePickerId
 * @var GameVersion       $currentUserGameVersion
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
    'agreeSelector' => '.team_overview_agree',
]])

<div class="tab-pane fade" id="routes" role="tabpanel" aria-labelledby="routes_tab">
    <div id="team_run_sheet" class="team_run_sheet" aria-busy="false">
        @include('team.runsheet.content', [
            'team' => $team,
            'teamOverview' => $teamOverview,
            'userCanAddRoute' => $userCanAddRoute,
            'userCanManageAgreedRoutes' => $userCanManageAgreedRoutes,
        ])
    </div>

    <h2 class="h4">{{ __('view_team.runsheet.all_routes') }}</h2>
    @include('common.dungeonroute.table', ['inlineId' => $inlineId, 'view' => 'team', 'team' => $team])
</div>

@if($userCanAddRoute)
    @include('common.dungeonroute.picker', [
        'id' => $routePickerId,
        'title' => sprintf(__('view_team.edittabs.routes.picker_title'), $team->name),
        'sourceScope' => 'mine_without_team',
        'sourceTeam' => $team,
        'lockedGameVersion' => $currentUserGameVersion,
        'max' => TeamAddRoutesFormRequest::MAX_ROUTES_PER_REQUEST,
        'actionUrl' => sprintf('/ajax/team/%s/route', $team->public_key),
        'openButtonSelector' => '#add_route_btn',
    ])
@endif
