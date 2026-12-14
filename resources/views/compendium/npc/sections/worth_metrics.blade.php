<?php

use App\Models\Npc\NpcWorthMetric;
use Illuminate\Support\Collection;

/**
 * The section title + tooltip live in the parent record section's label rail (see show.blade.php). Only included
 * when there is something to show.
 *
 * @var Collection<int, NpcWorthMetric> $worthMetrics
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

$showWipes = $worthMetrics->contains(static fn(NpcWorthMetric $metric) => $metric->boss_attempts !== null);
$hasAny    = static fn(string $field): bool => $worthMetrics->contains(static fn(NpcWorthMetric $metric) => $metric->{$field} > 0);
$columns   = array_filter([
    'runs'       => true,
    'killed'     => true,
    'wipes'      => $showWipes,
    'health'     => true,
    'damage'     => true,
    'deaths'     => true,
    'interrupts' => true,
    'dispels'    => $hasAny('dispelled'),
    'purges'     => $hasAny('purged'),
    'healing'    => $hasAny('healing'),
]);

$worthMetricsByDungeon = $worthMetrics->groupBy('dungeon_id');
?>
@foreach($worthMetricsByDungeon as $dungeonWorthMetrics)
    @if($worthMetricsByDungeon->count() > 1)
        <div class="fw-bold mb-1">{{ __($dungeonWorthMetrics->first()->dungeon?->name ?? '') }}</div>
    @endif
    <div class="table-responsive">
        <table class="compendium_table compendium_worth_metrics">
            <thead>
            <tr>
                <th>{{ __(sprintf('%s.header_key_level', $translationKey)) }}</th>
                @foreach(array_keys($columns) as $header)
                    <th>
                        {{ __(sprintf('%s.header_%s', $translationKey, $header)) }}
                        <i class="fas fa-info-circle" data-bs-toggle="tooltip" data-bs-placement="top"
                           title="{{ __(sprintf('%s.header_%s_tooltip', $translationKey, $header)) }}"></i>
                    </th>
                @endforeach
            </tr>
            </thead>
            <tbody class="text-nowrap">
            @foreach($dungeonWorthMetrics as $metric)
                <?php
                /** @var NpcWorthMetric $metric */
                $killRate         = $metric->getKillRate();
                $wipeRate         = $metric->getWipeRate();
                $healthMultiplier = $metric->getEffectiveHealthMultiplier();
                $damage           = $metric->getDamageDonePerUnitSecond();
                $interrupts       = $metric->getInterruptsPerUnitMinute();
                $interruptedShare = $metric->getInterruptedShare();
                $dispels          = $metric->getDispelsPerUnitMinute();
                $purges           = $metric->getPurgesPerUnitMinute();
                $healing          = $metric->getHealingPerUnitSecond();
                ?>
                <tr>
                    <td>
                        @if($metric->key_level_max === null)
                            {{ __(sprintf('%s.key_level_open', $translationKey), ['min' => $metric->key_level_min]) }}
                        @else
                            {{ __(sprintf('%s.key_level_range', $translationKey), ['min' => $metric->key_level_min, 'max' => $metric->key_level_max]) }}
                        @endif
                    </td>
                    <td>{{ $metric->run_count }}</td>
                    <td>
                        {{ $killRate === null ? $none : __(sprintf('%s.killed', $translationKey), ['percentage' => $percentage($killRate), 'count' => $metric->runs_killed, 'total' => $metric->run_count]) }}
                    </td>
                    @if(isset($columns['wipes']))
                        <td>
                            {{ $wipeRate === null ? $none : __(sprintf('%s.wipes', $translationKey), ['percentage' => $percentage($wipeRate), 'count' => $metric->boss_attempts - $metric->boss_kills, 'total' => $metric->boss_attempts]) }}
                        </td>
                    @endif
                    <td>
                        {{ $healthMultiplier === null ? $none : __(sprintf('%s.health', $translationKey), ['multiplier' => number_format($healthMultiplier, 2)]) }}
                    </td>
                    <td>{{ $damage === null ? $none : __(sprintf('%s.per_second', $translationKey), ['value' => $short($damage)]) }}</td>
                    <td>{{ $metric->player_deaths }}</td>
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
@endforeach
