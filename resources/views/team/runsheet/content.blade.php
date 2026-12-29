<?php

use App\Logic\Structs\KeyLevelRange;
use App\Models\Team;
use App\Service\DungeonRoute\Dtos\KeyLevelCoverageRow;
use App\Service\Team\Dtos\TeamOverview;
use App\Service\Team\Enums\TeamOverviewNotice;
use Illuminate\Support\HtmlString;

/**
 * Rendered with the page, and again by itself for every lineup chosen or row opened on it.
 *
 * @var Team               $team
 * @var TeamOverview|null  $teamOverview
 * @var bool               $userCanAddRoute
 * @var bool               $userCanManageAssignedRoutes
 * @var bool               $isOpen       Whether the row of the overview's dungeon is open
 * @var KeyLevelRange|null $wantedLevels The gap that is being filled
 */
$isOpen       ??= false;
$wantedLevels ??= null;
$rows         = $teamOverview?->getKeyLevelCoverageRows() ?? collect();
$missingCount  = $rows->reject(static fn(KeyLevelCoverageRow $row): bool => $row->hasRoute() || $row->hasOutdatedRoute())->count();
$outdatedCount = $rows->filter(static fn(KeyLevelCoverageRow $row): bool => $row->hasOutdatedRoute())->count();
?>
{{-- Without routes there is nothing to assign: the overview tells what to do about that --}}
@if($teamOverview === null || $teamOverview->getTeamDungeonRouteCount() === 0)
    <div class="team_run_sheet_content"></div>
@else
    <section class="team_run_sheet_content" aria-labelledby="team_run_sheet_heading"
             @if($userCanManageAssignedRoutes && $isOpen) data-context="{{ json_encode($teamOverview->getAssignedRouteContext()) }}" @endif>
        <div class="team_run_sheet_header">
            <h2 id="team_run_sheet_heading" class="h4">{{ __('view_team.runsheet.title', ['season' => __($teamOverview->season->name_long)]) }}</h2>
            @if($userCanManageAssignedRoutes && $missingCount > 0)
                <p>{{ trans_choice('view_team.runsheet.missing', $missingCount) }}</p>
            @endif
            @if($userCanManageAssignedRoutes && $outdatedCount > 0)
                <p>{{ trans_choice('view_team.runsheet.outdated', $outdatedCount) }}</p>
            @endif
        </div>
        {{-- The dungeon and key level of the address are the overview's --}}
        @include('team.overview.notices', [
            'teamOverview' => $teamOverview,
            'notices' => array_values(array_filter(
                $teamOverview->notices,
                static fn(TeamOverviewNotice $notice): bool => $notice === TeamOverviewNotice::LineupGone,
            )),
        ])
        @if($teamOverview->hasLineupChoice())
            <div class="team_run_sheet_lineups" role="group" aria-label="{{ __('view_team.overview.lineup') }}">
                <ul class="team_overview_lineups">
                    @include('team.overview.lineupchoices', [
                        'team' => $team,
                        'teamOverview' => $teamOverview,
                        'idPrefix' => 'team_run_sheet',
                        'fragment' => 'routes',
                    ])
                </ul>
                <p class="team_run_sheet_legend" aria-hidden="true">
                    <span><i class="key_level_coverage_swatch"></i> {{ __('view_team.runsheet.legend_lineup') }}</span>
                    <span><i class="key_level_coverage_swatch fallback"></i> {{ __('view_team.overview.assign.scope_team') }}</span>
                </p>
            </div>
        @endif

        @include('common.dungeonroute.coverage.keylevel', [
            'id' => 'team_run_sheet',
            'levels' => $teamOverview->season->getKeyLevelRange(),
            'rows' => $rows,
            'canFillGaps' => $userCanManageAssignedRoutes,
            'gapLabel' => __('view_team.runsheet.no_assigned_route'),
            'fallbackLabel' => __('view_team.overview.assign.scope_team'),
            'openDungeon' => $isOpen ? $teamOverview->dungeon : null,
            'openContent' => !$isOpen ? null : new HtmlString(view('team.runsheet.routes', [
                'teamOverview' => $teamOverview,
                'userCanAddRoute' => $userCanAddRoute,
                'userCanManageAssignedRoutes' => $userCanManageAssignedRoutes,
                'wantedLevels' => $userCanManageAssignedRoutes ? $wantedLevels : null,
            ])->render()),
        ])
    </section>
@endif
