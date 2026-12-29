<?php

use App\Logic\Structs\KeyLevelRange;
use App\Models\DungeonRoute\DungeonRoute;
use App\Service\Team\Dtos\TeamAssignedRouteCoverage;
use App\Service\Team\Dtos\TeamOverview;
use Illuminate\Support\Collection;

/**
 * @var TeamOverview                             $teamOverview
 * @var DungeonRoute                             $dungeonRoute
 * @var Collection<int, TeamAssignedRouteCoverage> $routeCoverage Where this route is the assigned one
 * @var bool                                     $userCanManageAssignedRoutes
 * @var string                                   $idPrefix
 * @var KeyLevelRange                            $proposedLevels To assign this route to, unless the moderator changes them
 */
$earlierSeason = $teamOverview->getEarlierSeason($dungeonRoute);
?>
@if($earlierSeason !== null)
    @include('team.overview.earlierseason', ['earlierSeason' => $earlierSeason])
@endif
@foreach($routeCoverage->groupBy(static fn(TeamAssignedRouteCoverage $coverage): int => $coverage->assignedRoute->id) as $assignedCoverage)
    <?php
    $assignedRoute  = $assignedCoverage->first()->assignedRoute;
    $continuation = $teamOverview->continuations->get($assignedRoute->id);
    $levelLabels = $assignedCoverage->map(static fn(TeamAssignedRouteCoverage $coverage): string => $coverage->levels->getLabel())->implode(', ');
    ?>
    <div class="team_overview_assignment">
        <span class="team_overview_assignment_text">
            @if($earlierSeason === null)
                <i class="fas fa-check" aria-hidden="true"></i>
            @endif
            {{ __($teamOverview->hasLineupChoice() && $assignedRoute->isTeamDefault() ? 'view_team.overview.assigned_for_team' : 'view_team.overview.assigned_for', ['levels' => $levelLabels]) }}
        </span>
        @if($userCanManageAssignedRoutes)
            <button type="button" id="{{ $idPrefix }}_change_{{ $assignedRoute->id }}" class="btn btn-sm btn-link team_overview_assign"
                    data-public-key="{{ $dungeonRoute->public_key }}" data-title="{{ $dungeonRoute->title }}"
                    data-assigned-route-id="{{ $assignedRoute->id }}"
                    data-level-min="{{ $assignedRoute->level_min }}" data-level-max="{{ $assignedRoute->level_max }}">
                {{ __('view_team.overview.change') }}
                <span class="visually-hidden">{{ $dungeonRoute->title }}</span>
            </button>
        @endif
    </div>
    @if($continuation !== null)
        @include('team.overview.continuation', [
            'id' => sprintf('%s_continue_%d', $idPrefix, $assignedRoute->id),
            'assignedRouteId' => $assignedRoute->id,
            'dungeonRoute' => $dungeonRoute,
            'continuation' => $continuation,
            'season' => $teamOverview->season,
        ])
    @endif
@endforeach
@if($userCanManageAssignedRoutes)
    <button type="button" id="{{ $idPrefix }}_assign_{{ $dungeonRoute->id }}"
            class="btn btn-sm {{ $routeCoverage->isEmpty() ? 'btn-secondary' : 'btn-link' }} team_overview_assign"
            data-public-key="{{ $dungeonRoute->public_key }}" data-title="{{ $dungeonRoute->title }}"
            data-level-min="{{ $proposedLevels->min }}" data-level-max="{{ $proposedLevels->max }}">
        {{ __($routeCoverage->isEmpty() ? 'view_team.overview.assign_route' : 'view_team.overview.add_levels') }}
        <span class="visually-hidden">{{ $dungeonRoute->title }}</span>
    </button>
@endif
