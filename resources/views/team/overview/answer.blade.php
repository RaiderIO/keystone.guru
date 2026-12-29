<?php

use App\Models\DungeonRoute\DungeonRoute;
use App\Service\DungeonRoute\DungeonRouteEnemyForcesPageResolver;
use App\Service\Team\Dtos\TeamAgreedRouteCoverage;
use App\Service\Team\Dtos\TeamOverview;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * @var TeamOverview                                             $teamOverview
 * @var Collection<int, Collection<int, TeamAgreedRouteCoverage>> $coverageByRouteId
 * @var DungeonRouteEnemyForcesPageResolver                      $pullForcesResolver
 * @var bool                                                     $userCanAddRoute
 * @var bool                                                     $userCanManageAgreedRoutes
 */

$dungeonName        = __($teamOverview->dungeon->name);
$answer             = $teamOverview->getAnswer();
$answerDungeonRoute = $teamOverview->getAnswerDungeonRoute();
$hasDungeonRoutes   = $teamOverview->dungeonRoutes->isNotEmpty();
?>
<div class="team_overview_result {{ $hasDungeonRoutes ? '' : 'team_overview_result_empty' }}">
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
                        <h3 class="hero_title">{{ __('view_team.overview.no_agreed_route', ['dungeon' => $dungeonName, 'level' => $teamOverview->keyLevel]) }}</h3>
                        <p class="mb-0">
                            @if($userCanManageAgreedRoutes)
                                {{ __('view_team.overview.no_agreed_route_moderator') }}
                            @elseif($teamOverview->getDungeonCoverage()->isEmpty())
                                {{ __('view_team.overview.no_agreed_route_dungeon_member') }}
                            @else
                                {{ __('view_team.overview.no_agreed_route_member') }}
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

    @if($hasDungeonRoutes)
        <section class="team_overview_routes" aria-labelledby="team_overview_routes_heading">
            <h2 id="team_overview_routes_heading" class="h5">
                {{ __('view_team.overview.all_routes', ['dungeon' => $dungeonName]) }}
                <span class="text-body-secondary fw-normal">{{ $teamOverview->dungeonRoutes->count() }}</span>
            </h2>
            <div class="dungeonroute_leaderboard dungeonroute_leaderboard_narrow">
                @foreach($teamOverview->dungeonRoutes as $dungeonRoute)
                    <?php
                    /** @var DungeonRoute $dungeonRoute */
                    $routeCoverage = $coverageByRouteId->get($dungeonRoute->id, collect());
                    ?>
                    @include('common.dungeonroute.cardrow', [
                        'dungeonroute' => $dungeonRoute,
                        'cache' => false,
                        'pullForcesResolver' => $pullForcesResolver,
                        'footer' => $routeCoverage->isEmpty() && !$userCanManageAgreedRoutes ? null : new HtmlString(view('team.overview.rowfooter', [
                            'teamOverview' => $teamOverview,
                            'dungeonRoute' => $dungeonRoute,
                            'routeCoverage' => $routeCoverage,
                            'userCanManageAgreedRoutes' => $userCanManageAgreedRoutes,
                        ])->render()),
                    ])
                @endforeach
            </div>
        </section>
    @endif
</div>
