<?php

use App\Models\Team;
use App\Models\Team\TeamLineup;
use App\Service\Team\Dtos\TeamOverview;

/**
 * @var Team         $team
 * @var TeamOverview $teamOverview
 * @var string       $idPrefix
 * @var string|null  $fragment The tab the links open, null for the first one
 */
$fragment ??= null;
?>
@foreach($teamOverview->lineups as $lineupChoice)
    <?php /** @var TeamLineup $lineupChoice */ ?>
    <li>
        <a id="{{ $idPrefix }}_lineup_{{ $lineupChoice->id }}" class="team_overview_choice team_overview_lineup"
           href="{{ route('team.edit', ['team' => $team, ...$teamOverview->getChoice(lineup: $lineupChoice)->toArray()]) }}{{ $fragment === null ? '' : sprintf('#%s', $fragment) }}"
           data-lineup="{{ $lineupChoice->id }}"
           @if($lineupChoice->is($teamOverview->lineup)) aria-current="true" @endif>
            @include('team.overview.lineupname', ['lineup' => $lineupChoice])
        </a>
    </li>
@endforeach
