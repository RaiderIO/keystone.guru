<?php

use App\Service\DungeonRoute\DungeonRouteEnemyForcesPageResolver;
use App\Service\Team\Dtos\TeamOverview;
use Illuminate\Support\HtmlString;

/**
 * @var TeamOverview                        $teamOverview
 * @var DungeonRouteEnemyForcesPageResolver $pullForcesResolver
 * @var bool                                $userCanAddRoute
 * @var bool                                $userCanManageAssignedRoutes
 */

$dungeonName        = __($teamOverview->dungeon->name);
$answer             = $teamOverview->getAnswer();
$answerDungeonRoute = $teamOverview->getAnswerDungeonRoute();
$hasDungeonRoutes   = $teamOverview->dungeonRoutes->isNotEmpty();
// Every level would say that there is no assigned route, which the introduction above the dungeons does already
$showsAnswer       = !$teamOverview->isStarting || !$hasDungeonRoutes;
?>
<div class="team_overview_result {{ $hasDungeonRoutes && $showsAnswer ? '' : 'team_overview_result_single' }}">
    @if($showsAnswer)
        <section id="team_overview_answer" class="team_overview_answer" tabindex="-1" aria-labelledby="team_overview_answer_heading">
            <h2 id="team_overview_answer_heading" class="visually-hidden">
                {{ __('view_team.overview.answer_heading', ['dungeon' => $dungeonName, 'level' => $teamOverview->keyLevel]) }}
            </h2>

            @if($answer !== null && $answerDungeonRoute !== null)
                @include('common.dungeonroute.cardhero', [
                    'dungeonroute' => $answerDungeonRoute,
                    'cache' => false,
                    'pullForcesResolver' => $pullForcesResolver,
                    'status' => new HtmlString(view('team.overview.answerstatus', [
                        'answer' => $answer,
                        'dungeonRoute' => $answerDungeonRoute,
                        'season' => $teamOverview->season,
                        'earlierSeason' => $teamOverview->getEarlierSeason($answerDungeonRoute),
                        'continuation' => $teamOverview->continuations->get($answer->assignedRoute->id),
                        // Without a choice of lineups there is nothing the team's default is an exception to
                        'lineup' => $teamOverview->hasLineupChoice() ? $teamOverview->lineup : null,
                    ])->render()),
                    'showOpenButton' => true,
                    'alwaysShowEnemyForces' => true,
                ])
            @else
                <div class="card_dungeonroute hero team_overview_no_answer"
                     style="background-image: url('{{ $teamOverview->dungeon->getImageUrl() }}');">
                    <div class="hero_scrim d-flex flex-column justify-content-end p-3">
                        @if($hasDungeonRoutes)
                            <h3 class="hero_title">{{ __('view_team.overview.no_assigned_route', ['dungeon' => $dungeonName, 'level' => $teamOverview->keyLevel]) }}</h3>
                            <p class="mb-0">
                                @if($userCanManageAssignedRoutes)
                                    {{ __('view_team.overview.no_assigned_route_moderator') }}
                                @elseif($teamOverview->getDungeonCoverage()->isEmpty())
                                    {{ __('view_team.overview.no_assigned_route_dungeon_member') }}
                                @else
                                    {{ __('view_team.overview.no_assigned_route_member') }}
                                @endif
                            </p>
                        @else
                            <h3 class="hero_title">{{ __('view_team.overview.no_dungeon_routes', ['dungeon' => $dungeonName]) }}</h3>
                            <p class="{{ $userCanAddRoute ? '' : 'mb-0' }}">
                                {{ __($userCanAddRoute ? 'view_team.overview.no_dungeon_routes_collaborator' : 'view_team.overview.no_dungeon_routes_member') }}
                            </p>
                            @if($userCanAddRoute)
                                <div>
                                    <button type="button" class="btn btn-accent team_overview_add_routes">
                                        <i class="fas fa-plus" aria-hidden="true"></i> {{ __('view_team.edittabs.routes.add_route') }}
                                    </button>
                                </div>
                            @endif
                        @endif
                    </div>
                </div>
            @endif
        </section>
    @endif

    @if($hasDungeonRoutes)
        <section @if(!$showsAnswer) id="team_overview_answer" tabindex="-1" @endif
                 class="team_overview_routes {{ $showsAnswer ? '' : 'team_overview_answer' }}" aria-labelledby="team_overview_routes_heading">
            <h2 id="team_overview_routes_heading" class="h5">
                {{ __('view_team.overview.all_routes', ['dungeon' => $dungeonName]) }}
                <span class="text-body-secondary fw-normal">{{ $teamOverview->dungeonRoutes->count() }}</span>
            </h2>
            <div class="dungeonroute_leaderboard {{ $showsAnswer ? 'dungeonroute_leaderboard_narrow' : '' }}">
                @include('team.overview.routelist', [
                    'teamOverview' => $teamOverview,
                    'pullForcesResolver' => $pullForcesResolver,
                    'userCanManageAssignedRoutes' => $userCanManageAssignedRoutes,
                    'idPrefix' => 'team_overview',
                ])
            </div>
        </section>
    @endif
</div>
