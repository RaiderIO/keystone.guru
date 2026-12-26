<?php

use App\Logic\Structs\KeyLevelRange;
use App\Models\DungeonRoute\DungeonRoute;
use App\Service\Team\Dtos\TeamAgreedRouteCoverage;
use App\Service\Team\Dtos\TeamOverview;
use Illuminate\Support\Collection;

/**
 * @var TeamOverview                             $teamOverview
 * @var DungeonRoute                             $dungeonRoute
 * @var Collection<int, TeamAgreedRouteCoverage> $routeCoverage Where this route is the agreed one
 * @var bool                                     $userCanManageAgreedRoutes
 * @var string                                   $idPrefix
 * @var KeyLevelRange                            $proposedLevels To agree on this route for, unless the moderator changes them
 */
$earlierSeason = $teamOverview->getEarlierSeason($dungeonRoute);
?>
@if($earlierSeason !== null)
    @include('team.overview.earlierseason', ['earlierSeason' => $earlierSeason])
@endif
@foreach($routeCoverage->groupBy(static fn(TeamAgreedRouteCoverage $coverage): int => $coverage->agreedRoute->id) as $agreedCoverage)
    <?php
    $agreedRoute  = $agreedCoverage->first()->agreedRoute;
    $continuation = $teamOverview->continuations->get($agreedRoute->id);
    $levelLabels = $agreedCoverage->map(static fn(TeamAgreedRouteCoverage $coverage): string => $coverage->levels->getLabel())->implode(', ');
    ?>
    <div class="team_overview_agreement">
        <span class="team_overview_agreement_text">
            @if($earlierSeason === null)
                <i class="fas fa-check" aria-hidden="true"></i>
            @endif
            {{ __($teamOverview->hasLineupChoice() && $agreedRoute->isTeamDefault() ? 'view_team.overview.agreed_for_team' : 'view_team.overview.agreed_for', ['levels' => $levelLabels]) }}
        </span>
        @if($userCanManageAgreedRoutes)
            <button type="button" id="{{ $idPrefix }}_change_{{ $agreedRoute->id }}" class="btn btn-sm btn-link team_overview_agree"
                    data-public-key="{{ $dungeonRoute->public_key }}" data-title="{{ $dungeonRoute->title }}"
                    data-agreed-route-id="{{ $agreedRoute->id }}"
                    data-level-min="{{ $agreedRoute->level_min }}" data-level-max="{{ $agreedRoute->level_max }}">
                {{ __('view_team.overview.change') }}
                <span class="visually-hidden">{{ $dungeonRoute->title }}</span>
            </button>
        @endif
    </div>
    @if($continuation !== null)
        @include('team.overview.continuation', [
            'id' => sprintf('%s_continue_%d', $idPrefix, $agreedRoute->id),
            'agreedRouteId' => $agreedRoute->id,
            'dungeonRoute' => $dungeonRoute,
            'continuation' => $continuation,
            'season' => $teamOverview->season,
        ])
    @endif
@endforeach
@if($userCanManageAgreedRoutes)
    <button type="button" id="{{ $idPrefix }}_agree_{{ $dungeonRoute->id }}"
            class="btn btn-sm {{ $routeCoverage->isEmpty() ? 'btn-secondary' : 'btn-link' }} team_overview_agree"
            data-public-key="{{ $dungeonRoute->public_key }}" data-title="{{ $dungeonRoute->title }}"
            data-level-min="{{ $proposedLevels->min }}" data-level-max="{{ $proposedLevels->max }}">
        {{ __($routeCoverage->isEmpty() ? 'view_team.overview.set_as_agreed' : 'view_team.overview.add_levels') }}
        <span class="visually-hidden">{{ $dungeonRoute->title }}</span>
    </button>
@endif
