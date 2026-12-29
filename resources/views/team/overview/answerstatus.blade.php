<?php

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Season;
use App\Models\Team\TeamLineup;
use App\Service\Team\Dtos\TeamAssignedRouteContinuation;
use App\Service\Team\Dtos\TeamAssignedRouteCoverage;

/**
 * @var TeamAssignedRouteCoverage          $answer
 * @var DungeonRoute                     $dungeonRoute
 * @var TeamLineup|null                  $lineup        The chosen lineup, null when the team has no lineups to choose from
 * @var Season                           $season
 * @var Season|null                      $earlierSeason The season the route was made for, when that is over
 * @var TeamAssignedRouteContinuation|null $continuation  Null when the user cannot bring it into $season
 */
$assignedLevels = $answer->assignedRoute->getKeyLevelRange();
?>
<div class="team_overview_answer_levels {{ $earlierSeason === null ? '' : 'outdated' }}">{{ $answer->levels->getLabel() }}</div>
@if($earlierSeason !== null)
    <p class="team_overview_answer_season">
        @include('team.overview.earlierseason', ['earlierSeason' => $earlierSeason])
    </p>
@endif
@if($lineup !== null)
    <p class="team_overview_answer_source">
        @if(!$answer->isTeamDefault())
            {{ __('view_team.overview.source_lineup', ['lineup' => $lineup->name]) }}
        @elseif($answer->levels == $assignedLevels)
            {{ __('view_team.overview.source_team', ['lineup' => $lineup->name]) }}
        @else
            {{ __('view_team.overview.source_team_partly', ['lineup' => $lineup->name, 'levels' => $assignedLevels->getLabel()]) }}
        @endif
    </p>
@endif
@if($continuation !== null)
    @include('team.overview.continuation', [
        'id' => 'team_overview_answer_continue',
        'assignedRouteId' => $answer->assignedRoute->id,
        'dungeonRoute' => $dungeonRoute,
        'continuation' => $continuation,
        'season' => $season,
    ])
@endif
