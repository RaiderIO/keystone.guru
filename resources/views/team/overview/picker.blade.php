<?php

use App\Models\Dungeon;
use App\Models\Team;
use App\Service\DungeonRoute\DungeonRouteEnemyForcesPageResolver;
use App\Service\DungeonRoute\DungeonRouteKillZoneServiceInterface;
use App\Service\Team\Dtos\TeamOverview;
use App\Service\Team\Dtos\TeamOverviewChoice;

/**
 * @var Team         $team
 * @var TeamOverview $teamOverview
 * @var bool         $userCanAddRoute
 * @var bool         $userCanManageAgreedRoutes
 */

$choiceUrl         = static fn(TeamOverviewChoice $choice): string => route('team.edit', ['team' => $team, ...$choice->toArray()]);
$dungeon           = $teamOverview->dungeon;
$keyLevel          = $teamOverview->keyLevel;

// Read by the dialog that agrees on a route
$context = $userCanManageAgreedRoutes ? $teamOverview->getAgreedRouteContext() : null;
?>
<div class="team_overview_content" data-url="{{ $choiceUrl($teamOverview->getChoice()) }}"
     @if($context !== null) data-context="{{ json_encode($context) }}" @endif>
    @include('team.overview.notices', ['teamOverview' => $teamOverview, 'notices' => $teamOverview->notices])

    <a href="#team_overview_answer" class="visually-hidden-focusable">{{ __('view_team.overview.skip_to_route') }}</a>

    @if($teamOverview->hasLineupChoice() || $userCanManageAgreedRoutes)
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
                @if($userCanManageAgreedRoutes)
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
                $isAgreed   = $teamOverview->hasAgreedRoute($dungeonChoice);
                $isOutdated = $teamOverview->hasOutdatedAgreedRoute($dungeonChoice);
                ?>
                <li>
                    <a id="team_overview_dungeon_{{ $dungeonChoice->id }}"
                       class="team_overview_choice team_overview_dungeon {{ $isAgreed ? 'agreed' : '' }} {{ $isOutdated ? 'outdated' : '' }}"
                       href="{{ $choiceUrl($teamOverview->getChoice(dungeon: $dungeonChoice)) }}"
                       @if($dungeonChoice->is($dungeon)) aria-current="true" @endif>
                        <span class="team_overview_dungeon_image" style="background-image: url('{{ $dungeonChoice->getImageUrl() }}');"></span>
                        <span class="team_overview_dungeon_name">{{ __($dungeonChoice->name) }}</span>
                        @if($isAgreed)
                            <i class="fas fa-check team_overview_check" aria-hidden="true"></i>
                        @elseif($isOutdated)
                            <i class="fas fa-history team_overview_check" aria-hidden="true"></i>
                            <span class="visually-hidden">{{ __('view_team.overview.outdated_route_short') }}</span>
                        @else
                            <span class="visually-hidden">{{ __('view_team.overview.no_agreed_route_short') }}</span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    </div>

    <div class="team_overview_group" role="group" aria-labelledby="team_overview_levels_label">
        <span id="team_overview_levels_label" class="team_overview_label">{{ __('view_team.overview.key_level') }}</span>
        <ul class="team_overview_levels">
            @foreach(range($teamOverview->season->key_level_min, $teamOverview->season->key_level_max) as $level)
                <?php
                $isAgreed   = $teamOverview->hasAgreedRoute($dungeon, $level);
                $isOutdated = $teamOverview->hasOutdatedAgreedRoute($dungeon, $level);
                ?>
                <li>
                    <a id="team_overview_level_{{ $level }}" class="team_overview_choice team_overview_level {{ $isAgreed ? 'agreed' : '' }} {{ $isOutdated ? 'outdated' : '' }}"
                       href="{{ $choiceUrl($teamOverview->getChoice(keyLevel: $level)) }}"
                       @if($level === $keyLevel) aria-current="true" @endif>
                        {{ $level }}
                        @if($isAgreed)
                            <i class="fas fa-check team_overview_check" aria-hidden="true"></i>
                            <span class="visually-hidden">{{ __('view_team.overview.agreed_route_short') }}</span>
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
            @if($teamOverview->dungeons->contains(static fn(Dungeon $dungeonChoice): bool => $teamOverview->hasOutdatedAgreedRoute($dungeonChoice)))
                <span><i class="fas fa-history"></i> {{ __('view_team.overview.legend_outdated') }}</span>
            @endif
        </p>
    </div>

    @include('team.overview.answer', [
        'teamOverview' => $teamOverview,
        'userCanAddRoute' => $userCanAddRoute,
        'userCanManageAgreedRoutes' => $userCanManageAgreedRoutes,
        // One query for the pulls of the large card and every row together
        'pullForcesResolver' => new DungeonRouteEnemyForcesPageResolver(
            app(DungeonRouteKillZoneServiceInterface::class),
            $teamOverview->dungeonRoutes,
        ),
    ])
</div>
