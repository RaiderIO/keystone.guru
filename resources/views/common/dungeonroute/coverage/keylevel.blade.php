<?php

use App\Logic\Structs\KeyLevelRange;
use App\Models\Dungeon;
use App\Service\DungeonRoute\Dtos\KeyLevelCoverageRow;
use App\Service\DungeonRoute\Dtos\KeyLevelCoverageSegment;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;

/**
 * Which key levels of each dungeon have a route: a row per dungeon, with the routes as bars on one key level axis. On a
 * phone the bars are a list. The script of the page handles the buttons, and renders this again with a row open.
 *
 * @var string                               $id
 * @var KeyLevelRange                        $levels        Of the axis
 * @var Collection<int, KeyLevelCoverageRow> $rows
 * @var bool                                 $canFillGaps   Makes every gap a button
 * @var string                               $gapLabel      What a gap says when it is not a button
 * @var string|null                          $fallbackLabel What a route is that is there for lack of a more specific one
 * @var Dungeon|null                         $openDungeon
 * @var Htmlable|null                        $openContent   The routes of $openDungeon
 */
$fallbackLabel ??= null;
$openDungeon   ??= null;
$openContent   ??= null;

$column = static fn(KeyLevelRange $range): string => sprintf('--from: %d; --span: %d;', $range->min - $levels->min + 1, $range->max - $range->min + 1);
// The lowest level and every fifth one
$ticks = array_filter(range($levels->min, $levels->max), static fn(int $level): bool => $level === $levels->min || $level % 5 === 0);
?>
<div class="key_level_coverage" style="--levels: {{ $levels->max - $levels->min + 1 }}; --first-tick: {{ (5 - $levels->min % 5) % 5 }};">
    <div class="key_level_coverage_axis" aria-hidden="true">
        <div class="key_level_coverage_ticks">
            @foreach($ticks as $tick)
                <span style="{{ $column(new KeyLevelRange($tick, $tick)) }}">+{{ $tick }}</span>
            @endforeach
        </div>
    </div>
    <ul class="key_level_coverage_rows">
        @foreach($rows as $row)
            <?php
            /** @var KeyLevelCoverageRow $row */
            $rowId       = sprintf('%s_%d', $id, $row->dungeon->id);
            $dungeonName = __($row->dungeon->name);
            $isOpen      = $openDungeon !== null && $row->dungeon->is($openDungeon);
            $hiddenHint  = !$canFillGaps || $row->hiddenLevels->isEmpty() ? null : __('view_common.dungeonroute.coverage.keylevel.hidden_levels', [
                'levels' => $row->hiddenLevels->map(static fn(KeyLevelRange $range): string => $range->getLabel())->implode(', '),
            ]);
            ?>
            <li class="key_level_coverage_row" data-dungeon="{{ $row->dungeon->slug }}">
                <h3 class="key_level_coverage_dungeon" id="{{ $rowId }}_name">
                    <span class="key_level_coverage_image" style="background-image: url('{{ $row->dungeon->getImageUrl() }}');"></span>
                    <span>{{ $dungeonName }}</span>
                    @if($hiddenHint !== null)
                        <i class="fas fa-eye-slash key_level_coverage_hidden" title="{{ $hiddenHint }}" data-bs-toggle="tooltip" aria-hidden="true"></i>
                        <span class="visually-hidden">{{ $hiddenHint }}</span>
                    @endif
                </h3>
                <ul class="key_level_coverage_lane" aria-labelledby="{{ $rowId }}_name">
                    @foreach($row->segments as $segment)
                        <?php
                        /** @var KeyLevelCoverageSegment $segment */
                        $route      = $segment->dungeonRoute;
                        $levelLabel = $segment->levels->getLabel();
                        $madeFor    = $segment->earlierSeason === null ? null : __('view_common.dungeonroute.coverage.keylevel.made_for', [
                            'season' => __($segment->earlierSeason->name_long),
                        ]);
                        ?>
                        <li style="{{ $column($segment->levels) }}">
                            @if($route !== null)
                                <a class="key_level_coverage_bar {{ $segment->isFallback ? 'fallback' : '' }} {{ $madeFor === null ? '' : 'outdated' }}"
                                   href="{{ route('dungeonroute.view', ['dungeon' => $row->dungeon, 'dungeonroute' => $route, 'title' => $route->getTitleSlug()]) }}"
                                   title="{{ implode('. ', array_filter([sprintf('%s: %s', $levelLabel, $route->title), $madeFor])) }}" data-bs-toggle="tooltip">
                                    <span class="key_level_coverage_levels">{{ $levelLabel }}</span>
                                    @if($madeFor !== null)
                                        <i class="fas fa-history" aria-hidden="true"></i>
                                    @endif
                                    <span class="key_level_coverage_title">{{ $route->title }}</span>
                                    @if($madeFor !== null)
                                        <span class="key_level_coverage_season">{{ $madeFor }}</span>
                                    @endif
                                    @if($segment->isFallback && $fallbackLabel !== null)
                                        <span class="key_level_coverage_source">{{ $fallbackLabel }}</span>
                                    @endif
                                </a>
                            @elseif($canFillGaps)
                                <button type="button" id="{{ $rowId }}_gap_{{ $segment->levels->min }}" class="key_level_coverage_gap"
                                        data-level-min="{{ $segment->levels->min }}" data-level-max="{{ $segment->levels->max }}"
                                        title="{{ __('view_common.dungeonroute.coverage.keylevel.fill_gap_levels', ['levels' => $levelLabel]) }}" data-bs-toggle="tooltip">
                                    <span class="key_level_coverage_levels">{{ $levelLabel }}</span>
                                    <i class="fas fa-plus" aria-hidden="true"></i>
                                    <span class="key_level_coverage_text">{{ __('view_common.dungeonroute.coverage.keylevel.fill_gap') }}</span>
                                </button>
                            @else
                                <span class="key_level_coverage_gap" title="{{ sprintf('%s: %s', $levelLabel, $gapLabel) }}" data-bs-toggle="tooltip">
                                    <span class="key_level_coverage_levels">{{ $levelLabel }}</span>
                                    <span class="key_level_coverage_text">{{ $gapLabel }}</span>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if($row->dungeonRouteCount > 0 || $isOpen)
                    <button type="button" id="{{ $rowId }}_toggle" class="key_level_coverage_toggle"
                            aria-expanded="{{ $isOpen ? 'true' : 'false' }}" aria-controls="{{ $rowId }}_routes">
                        {{ trans_choice('view_common.dungeonroute.coverage.keylevel.routes', $row->dungeonRouteCount) }}
                        <span class="visually-hidden">{{ $dungeonName }}</span>
                        <i class="fas fa-chevron-down" aria-hidden="true"></i>
                    </button>
                @else
                    <span class="key_level_coverage_toggle">{{ trans_choice('view_common.dungeonroute.coverage.keylevel.routes', 0) }}</span>
                @endif
                <div id="{{ $rowId }}_routes" class="key_level_coverage_routes" @if(!$isOpen) hidden @endif>
                    @if($isOpen)
                        @if($hiddenHint !== null)
                            <p class="key_level_coverage_hint"><i class="fas fa-eye-slash" aria-hidden="true"></i> {{ $hiddenHint }}</p>
                        @endif
                        {{ $openContent }}
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
</div>
