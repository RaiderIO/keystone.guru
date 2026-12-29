<?php

use App\Models\Team\TeamLineup;
use App\Service\Team\Dtos\TeamAgreedRouteCoverage;

/**
 * @var TeamAgreedRouteCoverage $answer
 * @var TeamLineup|null         $lineup The chosen lineup, null when the team has no lineups to choose from
 */
$agreedLevels = $answer->agreedRoute->getKeyLevelRange();
?>
<div class="team_overview_answer_levels">{{ $answer->levels->getLabel() }}</div>
@if($lineup !== null)
    <p class="team_overview_answer_source">
        @if(!$answer->isTeamDefault())
            {{ __('view_team.overview.source_lineup', ['lineup' => $lineup->name]) }}
        @elseif($answer->levels == $agreedLevels)
            {{ __('view_team.overview.source_team', ['lineup' => $lineup->name]) }}
        @else
            {{ __('view_team.overview.source_team_partly', ['lineup' => $lineup->name, 'levels' => $agreedLevels->getLabel()]) }}
        @endif
    </p>
@endif
