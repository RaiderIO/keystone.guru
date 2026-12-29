<?php

use App\Models\Team;
use App\Service\Team\Dtos\TeamOverview;

/**
 * @var Team              $team
 * @var TeamOverview|null $teamOverview
 * @var string            $inlineId
 * @var bool              $userCanAddRoute
 * @var bool              $userCanManageAssignedRoutes
 */
?>
@include('common.general.inline', ['path' => 'team/edittabs/overview', 'id' => $inlineId, 'options' => [
    'overviewUrl' => route('ajax.team.overview', ['team' => $team->public_key]),
    'assignedRouteUrl' => route('ajax.team.assignedroute.create', ['team' => $team->public_key]),
    'tabSelector' => '#overview_tab',
    'rootSelector' => '#team_overview',
    'statusSelector' => '#team_overview_status',
    'contentSelector' => '.team_overview_content',
    'choiceSelector' => '.team_overview_choice',
    'levelsSelector' => '.team_overview_levels',
    'answerSelector' => '#team_overview_answer',
    'answerHeadingSelector' => '#team_overview_answer :is(h2, h3)',
    'addRoutesSelector' => '.team_overview_add_routes',
    'headerAddRoutesSelector' => '#add_route_btn',
    'assignSelector' => '.team_overview_assign',
    'continueSelector' => '.team_overview_continue',
    'dialogSelector' => '#team_assign_modal',
]])

<div class="tab-pane fade show active" id="overview" role="tabpanel" aria-labelledby="overview_tab">
    <div id="team_overview" class="team_overview" aria-busy="false">
        @include('team.overview.content', [
            'team' => $team,
            'teamOverview' => $teamOverview,
            'userCanAddRoute' => $userCanAddRoute,
            'userCanManageAssignedRoutes' => $userCanManageAssignedRoutes,
        ])
    </div>
    <div id="team_overview_status" class="visually-hidden" role="status"></div>
</div>

@if($userCanManageAssignedRoutes && $teamOverview !== null)
    @include('team.overview.assignmodal', ['season' => $teamOverview->season])
@endif

@component('common.general.modal', ['id' => 'userreport_dungeonroute_modal'])
    @include('common.modal.userreport.dungeonroute')
@endcomponent
