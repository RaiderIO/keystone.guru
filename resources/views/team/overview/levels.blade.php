<?php

use App\Models\Dungeon;
use App\Service\Team\Dtos\TeamOverview;
use App\Service\Team\Dtos\TeamOverviewChoice;

/**
 * @var TeamOverview                         $teamOverview
 * @var callable(TeamOverviewChoice): string $choiceUrl
 */
?>
<div class="team_overview_group" role="group" aria-labelledby="team_overview_levels_label">
    <span id="team_overview_levels_label" class="team_overview_label">{{ __('view_team.overview.key_level') }}</span>
    <ul class="team_overview_levels">
        @foreach(range($teamOverview->season->key_level_min, $teamOverview->season->key_level_max) as $level)
            <?php
            $isAssigned   = $teamOverview->hasAssignedRoute($teamOverview->dungeon, $level);
            $isOutdated = $teamOverview->hasOutdatedAssignedRoute($teamOverview->dungeon, $level);
            ?>
            <li>
                <a id="team_overview_level_{{ $level }}" class="team_overview_choice team_overview_level {{ $isAssigned ? 'assigned' : '' }} {{ $isOutdated ? 'outdated' : '' }}"
                   href="{{ $choiceUrl($teamOverview->getChoice(keyLevel: $level)) }}"
                   @if($level === $teamOverview->keyLevel) aria-current="true" @endif>
                    {{ $level }}
                    @if($isAssigned)
                        <i class="fas fa-check team_overview_check" aria-hidden="true"></i>
                        <span class="visually-hidden">{{ __('view_team.overview.assigned_route_short') }}</span>
                    @elseif($isOutdated)
                        <i class="fas fa-history team_overview_check" aria-hidden="true"></i>
                        <span class="visually-hidden">{{ __('view_team.overview.outdated_route_short') }}</span>
                    @endif
                </a>
            </li>
        @endforeach
    </ul>
    <p class="team_overview_legend" aria-hidden="true">
        <span><i class="fas fa-check"></i> {{ __('view_team.overview.legend') }}</span>
        @if($teamOverview->dungeons->contains(static fn(Dungeon $dungeonChoice): bool => $teamOverview->hasOutdatedAssignedRoute($dungeonChoice)))
            <span><i class="fas fa-history"></i> {{ __('view_team.overview.legend_outdated') }}</span>
        @endif
    </p>
</div>
