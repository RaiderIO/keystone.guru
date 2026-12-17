<?php

use App\Service\Npc\Dtos\NpcWorthScore;
use Illuminate\Support\Collection;

/**
 * The section title + tooltip live in the parent record section's label rail (see show.blade.php). Only included
 * when there is something to show.
 *
 * @var Collection<int, NpcWorthScore> $worthScores
 */

$translationKey = 'view_compendium.npc.sections.worth_metrics';
$none           = __(sprintf('%s.none', $translationKey));

$short = static function (float $value): string {
    return match (true) {
        $value >= 1_000_000 => sprintf('%sM', number_format($value / 1_000_000, 1)),
        $value >= 1_000     => sprintf('%sk', number_format($value / 1_000, 1)),
        $value >= 10        => number_format($value),
        default             => number_format($value, 1),
    };
};

$percentage = static fn(float $share): int => (int)round($share * 100);
$factor     = static fn(float $value): string => __(sprintf('%s.health', $translationKey), ['multiplier' => number_format($value, 2)]);

$showWipes = $worthScores->contains(static fn(NpcWorthScore $score) => $score->metric->boss_attempts !== null);
$hasAny    = static fn(string $field): bool => $worthScores->contains(static fn(NpcWorthScore $score) => $score->metric->{$field} > 0);
$columns   = array_filter([
    'runs'       => true,
    'value'      => true,
    'aoe'        => true,
    'danger'     => true,
    'annoyance'  => true,
    'health'     => true,
    'damage'     => true,
    'deaths'     => true,
    'interrupts' => true,
    'dispels'    => $hasAny('dispelled'),
    'purges'     => $hasAny('purged'),
    'healing'    => $hasAny('healing'),
]);

$keyLevelLabel = static fn(NpcWorthScore $score): string => $score->metric->key_level_max === null
    ? __(sprintf('%s.key_level_open', $translationKey), ['min' => $score->metric->key_level_min])
    : __(sprintf('%s.key_level_range', $translationKey), ['min' => $score->metric->key_level_min, 'max' => $score->metric->key_level_max]);

/**
 * A header's label split before its last word, so the info icon can be bound to that word and never wraps onto a
 * line of its own.
 *
 * @return array{string, string}
 */
$headerLabel = static function (string $header) use ($translationKey): array {
    $words    = explode(' ', __(sprintf('%s.header_%s', $translationKey, $header)));
    $lastWord = array_pop($words);

    return [implode(' ', $words), $lastWord];
};

$worthScoresByDungeon = $worthScores->groupBy(static fn(NpcWorthScore $score) => $score->metric->dungeon_id);
?>
@foreach($worthScoresByDungeon as $dungeonId => $dungeonWorthScores)
    <?php
    $firstMetric = $dungeonWorthScores->first()->metric;
    ?>
    <div class="mb-1">
        @if($worthScoresByDungeon->count() > 1)
            <span class="fw-bold">{{ __($firstMetric->dungeon?->name ?? '') }}</span>
        @endif
        @if($firstMetric->season !== null)
            <small class="text-muted compendium_worth_scores_season">{{ __(sprintf('%s.season', $translationKey), ['season' => $firstMetric->season->name_long]) }}</small>
        @endif
    </div>
    <div class="table-responsive">
        <table class="compendium_table compendium_worth_scores">
            <thead>
            <tr>
                <th>{{ __(sprintf('%s.header_key_level', $translationKey)) }}</th>
                @foreach(array_keys(array_filter(['score' => true, 'killed' => true, 'wipes' => $showWipes, 'runs' => true])) as $header)
                    <?php [$labelStart, $labelEnd] = $headerLabel($header); ?>
                    <th>
                        {{ $labelStart }}
                        <span class="text-nowrap">{{ $labelEnd }}&nbsp;<i class="fas fa-info-circle" data-bs-toggle="tooltip"
                                                                       data-bs-placement="top"
                                                                       title="{{ __(sprintf('%s.header_%s_tooltip', $translationKey, $header)) }}"></i></span>
                    </th>
                @endforeach
            </tr>
            </thead>
            <tbody class="text-nowrap">
            @foreach($dungeonWorthScores as $worthScore)
                <?php
                /** @var NpcWorthScore $worthScore */
                $metric   = $worthScore->metric;
                $killRate = $metric->getKillRate();
                $wipeRate = $metric->getWipeRate();
                ?>
                <tr>
                    <td>{{ $keyLevelLabel($worthScore) }}</td>
                    <td>
                        @if($worthScore->getRoundedScore() === null)
                            {{ $none }}
                        @else
                            <span @class([
                                'fw-bold',
                                'text-success' => $worthScore->getRoundedScore() >= 0.5,
                                'text-danger'  => $worthScore->getRoundedScore() <= -0.5,
                            ])>{{ $worthScore->getFormattedScore() }}</span>
                            <span class="small text-body-secondary ms-1">{{ __(sprintf('%s.rating_%s', $translationKey, $worthScore->getRating())) }}</span>
                        @endif
                    </td>
                    <td>
                        {{ $killRate === null ? $none : __(sprintf('%s.killed', $translationKey), ['percentage' => $percentage($killRate), 'count' => $metric->runs_killed, 'total' => $metric->run_count]) }}
                    </td>
                    @if($showWipes)
                        <td>
                            {{ $wipeRate === null ? $none : __(sprintf('%s.wipes', $translationKey), ['percentage' => $percentage($wipeRate), 'count' => $metric->boss_attempts - $metric->boss_kills, 'total' => $metric->boss_attempts]) }}
                        </td>
                    @endif
                    <td>{{ $metric->run_count }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <p class="small text-body-secondary mt-2 mb-1">{{ __(sprintf('%s.score_explanation', $translationKey)) }}</p>

    <button class="btn btn-sm btn-secondary mt-1 mb-2 collapsed compendium_worth_toggle" type="button"
            data-bs-toggle="collapse" data-bs-target="#worth_components_{{ $dungeonId }}" aria-expanded="false"
            aria-controls="worth_components_{{ $dungeonId }}">
        <i class="fas fa-chevron-down compendium_worth_toggle_icon"></i>
        <span class="compendium_worth_toggle_show">{{ __(sprintf('%s.components_toggle_show', $translationKey)) }}</span>
        <span class="compendium_worth_toggle_hide">{{ __(sprintf('%s.components_toggle_hide', $translationKey)) }}</span>
    </button>
    <div id="worth_components_{{ $dungeonId }}" class="collapse">
        <p class="small mb-1">{{ __(sprintf('%s.components_intro', $translationKey)) }}</p>
        <ul class="small mb-2 ps-3">
            @foreach(['value', 'aoe', 'danger', 'annoyance', 'deaths'] as $component)
                <li>{{ __(sprintf('%s.components_%s', $translationKey, $component), ['runs' => (int)config('keystoneguru.combat_log_worth_observations.metrics.score.min_runs_seen_for_deaths')]) }}</li>
            @endforeach
        </ul>
        <p class="small text-body-secondary mb-2">{{ __(sprintf('%s.components_formula', $translationKey)) }}</p>
        <div class="table-responsive">
            <table class="compendium_table compendium_worth_metrics">
                <thead>
                <tr>
                    <th>{{ __(sprintf('%s.header_key_level', $translationKey)) }}</th>
                    @foreach(array_keys($columns) as $header)
                        <?php [$labelStart, $labelEnd] = $headerLabel($header); ?>
                        <th>
                            {{ $labelStart }}
                            <span class="text-nowrap">{{ $labelEnd }}&nbsp;<i class="fas fa-info-circle" data-bs-toggle="tooltip"
                                                                           data-bs-placement="top"
                                                                           title="{{ __(sprintf('%s.header_%s_tooltip', $translationKey, $header)) }}"></i></span>
                        </th>
                    @endforeach
                </tr>
                </thead>
                <tbody class="text-nowrap">
                @foreach($dungeonWorthScores as $worthScore)
                    <?php
                    /** @var NpcWorthScore $worthScore */
                    $metric           = $worthScore->metric;
                    $healthMultiplier = $metric->getEffectiveHealthMultiplier();
                    $damage           = $metric->getDamageDonePerUnitSecond();
                    $interrupts       = $metric->getInterruptsPerUnitMinute();
                    $interruptedShare = $metric->getInterruptedShare();
                    $dispels          = $metric->getDispelsPerUnitMinute();
                    $purges           = $metric->getPurgesPerUnitMinute();
                    $healing          = $metric->getHealingPerUnitSecond();
                    ?>
                    <tr>
                        <td>{{ $keyLevelLabel($worthScore) }}</td>
                        <td>{{ $metric->run_count }}</td>
                        <td>
                            @if($worthScore->value === null)
                                {{ $none }}
                            @else
                                {{ __(sprintf('%s.value', $translationKey), ['multiplier' => number_format($worthScore->value, 2), 'health' => $short($worthScore->effectiveHealthPerForce ?? 0)]) }}
                            @endif
                        </td>
                        <td>{{ $factor($worthScore->aoeFactor) }}</td>
                        <td>{{ $worthScore->danger === null ? $none : $factor($worthScore->danger) }}</td>
                        <td>{{ $worthScore->annoyance === null ? $none : __(sprintf('%s.per_minute', $translationKey), ['value' => $short($worthScore->annoyance)]) }}</td>
                        <td>
                            {{ $healthMultiplier === null ? $none : $factor($healthMultiplier) }}
                        </td>
                        <td>{{ $damage === null ? $none : __(sprintf('%s.per_second', $translationKey), ['value' => $short($damage)]) }}</td>
                        <td>
                            @if($worthScore->deathsPerRun === null)
                                {{ $metric->player_deaths }}
                            @else
                                {{ __(sprintf('%s.deaths_per_run', $translationKey), ['count' => $metric->player_deaths, 'value' => number_format($worthScore->deathsPerRun, 2)]) }}
                            @endif
                        </td>
                        <td>
                            @if($interrupts === null)
                                {{ $none }}
                            @else
                                {{ __(sprintf('%s.interrupts', $translationKey), ['value' => $short($interrupts), 'percentage' => $percentage($interruptedShare ?? 0)]) }}
                            @endif
                        </td>
                        @if(isset($columns['dispels']))
                            <td>{{ $dispels === null ? $none : __(sprintf('%s.per_minute', $translationKey), ['value' => $short($dispels)]) }}</td>
                        @endif
                        @if(isset($columns['purges']))
                            <td>{{ $purges === null ? $none : __(sprintf('%s.per_minute', $translationKey), ['value' => $short($purges)]) }}</td>
                        @endif
                        @if(isset($columns['healing']))
                            <td>{{ $healing === null ? $none : __(sprintf('%s.per_second', $translationKey), ['value' => $short($healing)]) }}</td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endforeach
