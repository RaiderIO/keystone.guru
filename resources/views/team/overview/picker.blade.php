<?php

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Team;
use App\Models\Team\TeamAgreedRoute;
use App\Models\Team\TeamLineupSlot;
use App\Service\DungeonRoute\DungeonRouteEnemyForcesPageResolver;
use App\Service\DungeonRoute\DungeonRouteKillZoneServiceInterface;
use App\Service\Team\Dtos\TeamAgreedRouteCoverage;
use App\Service\Team\Dtos\TeamOverview;
use App\Service\Team\Dtos\TeamOverviewChoice;

/**
 * @var Team         $team
 * @var TeamOverview $teamOverview
 * @var bool         $userCanAddRoute
 * @var bool         $userCanManageAgreedRoutes
 */

$choiceUrl         = static fn(TeamOverviewChoice $choice): string => route('team.edit', ['team' => $team, ...$choice->toArray()]);
$lineup            = $teamOverview->lineup;
$dungeon           = $teamOverview->dungeon;
$dungeonName       = __($dungeon->name);
$keyLevel          = $teamOverview->keyLevel;
$dungeonCoverage   = $teamOverview->getDungeonCoverage();
$coverageByRouteId = $dungeonCoverage->groupBy(static fn(TeamAgreedRouteCoverage $coverage): int => $coverage->agreedRoute->dungeon_route_id);

// Read by the dialog that agrees on a route
$context = !$userCanManageAgreedRoutes ? null : [
    'lineup'       => $lineup === null ? null : ['id' => $lineup->id, 'name' => $lineup->name],
    'agreedRoutes' => $teamOverview->agreedRoutes->map(static fn(TeamAgreedRoute $agreedRoute): array => [
        'id'        => $agreedRoute->id,
        'lineupId'  => $agreedRoute->team_lineup_id,
        'levels'    => ['min' => $agreedRoute->level_min, 'max' => $agreedRoute->level_max],
        'publicKey' => $agreedRoute->dungeonRoute->public_key,
        // The title of an unpublished route is its author's business
        'title'     => in_array($agreedRoute->dungeonRoute->published_state_id, DungeonRoute::OPEN_TO_TEAM_PUBLISHED_STATE_IDS, true)
            ? $agreedRoute->dungeonRoute->title
            : null,
    ])->values(),
];
?>
<div class="team_overview_content" data-url="{{ $choiceUrl($teamOverview->getChoice()) }}"
     @if($context !== null) data-context="{{ json_encode($context) }}" @endif>
    @if($teamOverview->notices !== [])
        <div class="team_overview_notices" role="status">
            <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
            <div>
                @foreach($teamOverview->notices as $notice)
                    <p class="mb-0">
                        {{ __(sprintf('view_team.overview.notices.%s', $notice->value), [
                            'lineup'  => $lineup->name ?? __('view_team.overview.agree.scope_team'),
                            'dungeon' => $dungeonName,
                            'season'  => __($teamOverview->season->name_long),
                            'min'     => $teamOverview->season->key_level_min,
                            'max'     => $teamOverview->season->key_level_max,
                            'level'   => $keyLevel,
                        ]) }}
                    </p>
                @endforeach
            </div>
        </div>
    @endif

    <a href="#team_overview_answer" class="visually-hidden-focusable">{{ __('view_team.overview.skip_to_route') }}</a>

    @if($teamOverview->hasLineupChoice() || $userCanManageAgreedRoutes)
        <div class="team_overview_group" role="group" aria-labelledby="team_overview_lineups_label">
            <span id="team_overview_lineups_label" class="team_overview_label">{{ __('view_team.overview.lineup') }}</span>
            <ul class="team_overview_lineups">
                @foreach($teamOverview->lineups as $lineupChoice)
                    <?php $tankSlot = $lineupChoice->slots->firstWhere('position', TeamLineupSlot::POSITION_TANK); ?>
                    <li>
                        @if($teamOverview->hasLineupChoice())
                            <a id="team_overview_lineup_{{ $lineupChoice->id }}" class="team_overview_choice team_overview_lineup"
                               href="{{ $choiceUrl($teamOverview->getChoice(lineup: $lineupChoice)) }}"
                               @if($lineupChoice->is($lineup)) aria-current="true" @endif>
                                @if($tankSlot !== null)
                                    <img src="{{ $tankSlot->characterClassSpecialization->icon_url }}" alt="" width="24" height="24">
                                @endif
                                {{ $lineupChoice->name }}
                            </a>
                        @else
                            <span class="team_overview_only_lineup">
                                @if($tankSlot !== null)
                                    <img src="{{ $tankSlot->characterClassSpecialization->icon_url }}" alt="" width="24" height="24">
                                @endif
                                {{ $lineupChoice->name }}
                            </span>
                        @endif
                    </li>
                @endforeach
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
                <?php $isAgreed = $teamOverview->coverage->get($dungeonChoice->id, collect())->isNotEmpty(); ?>
                <li>
                    <a id="team_overview_dungeon_{{ $dungeonChoice->id }}"
                       class="team_overview_choice team_overview_dungeon {{ $isAgreed ? 'agreed' : '' }}"
                       href="{{ $choiceUrl($teamOverview->getChoice(dungeon: $dungeonChoice)) }}"
                       @if($dungeonChoice->is($dungeon)) aria-current="true" @endif>
                        <span class="team_overview_dungeon_image" style="background-image: url('{{ $dungeonChoice->getImageUrl() }}');"></span>
                        <span class="team_overview_dungeon_name">{{ __($dungeonChoice->name) }}</span>
                        @if($isAgreed)
                            <i class="fas fa-check team_overview_check" aria-hidden="true"></i>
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
                <?php $isAgreed = $dungeonCoverage->contains(static fn(TeamAgreedRouteCoverage $coverage): bool => $coverage->levels->contains($level)); ?>
                <li>
                    <a id="team_overview_level_{{ $level }}" class="team_overview_choice team_overview_level {{ $isAgreed ? 'agreed' : '' }}"
                       href="{{ $choiceUrl($teamOverview->getChoice(keyLevel: $level)) }}"
                       @if($level === $keyLevel) aria-current="true" @endif>
                        {{ $level }}
                        @if($isAgreed)
                            <i class="fas fa-check team_overview_check" aria-hidden="true"></i>
                            <span class="visually-hidden">{{ __('view_team.overview.agreed_route_short') }}</span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
        <p class="team_overview_legend" aria-hidden="true">
            <i class="fas fa-check"></i> {{ __('view_team.overview.legend') }}
        </p>
    </div>

    @include('team.overview.answer', [
        'teamOverview' => $teamOverview,
        'coverageByRouteId' => $coverageByRouteId,
        'userCanAddRoute' => $userCanAddRoute,
        'userCanManageAgreedRoutes' => $userCanManageAgreedRoutes,
        // One query for the pulls of the large card and every row together
        'pullForcesResolver' => new DungeonRouteEnemyForcesPageResolver(
            app(DungeonRouteKillZoneServiceInterface::class),
            $teamOverview->dungeonRoutes,
        ),
    ])
</div>
