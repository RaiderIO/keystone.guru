<?php

use App\Models\Team;
use App\Service\DungeonRoute\DungeonRouteEnemyForcesPageResolver;
use App\Service\DungeonRoute\DungeonRouteKillZoneServiceInterface;
use App\Service\Team\Dtos\TeamOverview;
use App\Service\Team\Dtos\TeamOverviewChoice;

/**
 * @var Team         $team
 * @var TeamOverview $teamOverview
 * @var bool         $userCanAddRoute
 * @var bool         $userCanManageAssignedRoutes
 */

$choiceUrl         = static fn(TeamOverviewChoice $choice): string => route('team.edit', ['team' => $team, ...$choice->toArray()]);
$dungeon           = $teamOverview->dungeon;

// Read by the dialog that assigns a route
$context = $userCanManageAssignedRoutes ? $teamOverview->getAssignedRouteContext() : null;
?>
<div class="team_overview_content" data-url="{{ $choiceUrl($teamOverview->getChoice()) }}"
     @if($context !== null) data-context="{{ json_encode($context) }}" @endif>
    @include('team.overview.notices', ['teamOverview' => $teamOverview, 'notices' => $teamOverview->notices])

    <a href="#team_overview_answer" class="visually-hidden-focusable">{{ __('view_team.overview.skip_to_route') }}</a>

    @if($teamOverview->isStarting)
        @include('team.overview.start', [
            'team' => $team,
            'userCanManageAssignedRoutes' => $userCanManageAssignedRoutes,
        ])
    @endif

    @if($teamOverview->hasLineupChoice() || ($userCanManageAssignedRoutes && !($teamOverview->isStarting && $teamOverview->lineups->isEmpty())))
        <div class="team_overview_group" role="group" aria-labelledby="team_overview_lineups_label">
            <span id="team_overview_lineups_label" class="team_overview_label">{{ __('view_team.overview.lineup') }}</span>
            <ul class="team_overview_lineups">
                @if($teamOverview->hasLineupChoice())
                    @include('team.overview.lineupchoices', [
                        'team' => $team,
                        'teamOverview' => $teamOverview,
                        'idPrefix' => 'team_overview',
                    ])
                @else
                    @foreach($teamOverview->lineups as $onlyLineup)
                        <li>
                            <span class="team_overview_only_lineup">
                                @include('team.overview.lineupname', ['lineup' => $onlyLineup])
                            </span>
                        </li>
                    @endforeach
                @endif
                @if($userCanManageAssignedRoutes)
                    @if($teamOverview->lineups->isEmpty())
                        <li>{{ __('view_team.lineups.explanation_none') }}</li>
                    @endif
                    <li>
                        <button type="button" id="team_overview_new_lineup" class="btn btn-link team_lineups_new">
                            <i class="fas fa-plus" aria-hidden="true"></i> {{ __('view_team.lineups.new') }}
                        </button>
                    </li>
                @endif
            </ul>
        </div>
    @endif

    <div role="group" aria-label="{{ __('view_team.overview.dungeon') }}">
        <ul class="team_overview_dungeons">
            @foreach($teamOverview->dungeons as $dungeonChoice)
                <?php
                $isAssigned   = $teamOverview->hasAssignedRoute($dungeonChoice);
                $isOutdated = $teamOverview->hasOutdatedAssignedRoute($dungeonChoice);
                $hasRoutes  = $teamOverview->dungeonRouteCounts->has($dungeonChoice->id);
                ?>
                <li>
                    <a id="team_overview_dungeon_{{ $dungeonChoice->id }}"
                       class="team_overview_choice team_overview_dungeon {{ $isAssigned ? 'assigned' : '' }} {{ $isOutdated ? 'outdated' : '' }} {{ $teamOverview->isStarting && $hasRoutes ? 'has_routes' : '' }}"
                       href="{{ $choiceUrl($teamOverview->getChoice(dungeon: $dungeonChoice)) }}"
                       @if($dungeonChoice->is($dungeon)) aria-current="true" @endif>
                        <span class="team_overview_dungeon_image" style="background-image: url('{{ $dungeonChoice->getImageUrl() }}');"></span>
                        <span class="team_overview_dungeon_name">{{ __($dungeonChoice->name) }}</span>
                        @if($isAssigned)
                            <i class="fas fa-check team_overview_check" aria-hidden="true"></i>
                        @elseif($isOutdated)
                            <i class="fas fa-history team_overview_check" aria-hidden="true"></i>
                            <span class="visually-hidden">{{ __('view_team.overview.outdated_route_short') }}</span>
                        @elseif(!$teamOverview->isStarting)
                            <span class="visually-hidden">{{ __('view_team.overview.no_assigned_route_short') }}</span>
                        @elseif(!$hasRoutes)
                            <span class="visually-hidden">{{ __('view_team.overview.no_routes_short') }}</span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    </div>

    @if(!$teamOverview->isStarting)
        @include('team.overview.levels', ['teamOverview' => $teamOverview, 'choiceUrl' => $choiceUrl])
    @endif

    @include('team.overview.answer', [
        'teamOverview' => $teamOverview,
        'userCanAddRoute' => $userCanAddRoute,
        'userCanManageAssignedRoutes' => $userCanManageAssignedRoutes,
        // One query for the pulls of the large card and every row together
        'pullForcesResolver' => new DungeonRouteEnemyForcesPageResolver(
            app(DungeonRouteKillZoneServiceInterface::class),
            $teamOverview->dungeonRoutes,
        ),
    ])
</div>
