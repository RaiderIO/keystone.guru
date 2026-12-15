<?php

namespace App\Logic\NpcWorth;

use App\Models\Npc\NpcWorthMetric;
use App\Service\Npc\Dtos\NpcWorthScore;
use Illuminate\Support\Collection;

/**
 * Scores how worthwhile each NPC of one dungeon is to kill, per key level bracket:
 *
 *   score = log2(value * aoeFactor) - 0.5 * log2(danger) - 0.05 * annoyance - deathsPerRun
 *
 * Value and danger are relative to the median NPC of the same dungeon and bracket, so a score only compares NPCs of
 * one dungeon and bracket. The weights are a first guess that ranked 24 researched runs sensibly; nothing measured
 * them against ground truth.
 */
class NpcWorthScoreCalculator
{
    public const float DANGER_WEIGHT    = 0.5;
    public const float ANNOYANCE_WEIGHT = 0.05;
    public const float DEATHS_WEIGHT    = 1.0;

    /** Keeps one NPC that barely hits, or hits very hard, from outweighing every other component */
    public const float MAX_ABS_LOG2_DANGER = 2.0;

    /** Below one unit-minute in combat, a handful of kicks reads as an absurd rate per minute */
    public const int MIN_ENGAGED_MS_FOR_ANNOYANCE = 60_000;

    public const float AOE_FACTOR_ALONE = 0.7;
    public const float AOE_FACTOR_PAIR  = 0.85;
    public const float AOE_FACTOR_PACK  = 1.0;

    /**
     * @param array<int, int>   $enemyForcesByNpcId NPC id => enemy forces in the dungeon's current mapping
     * @param array<int, float> $aoeFactorByNpcId   NPC id => {@see self::getAoeFactor()}; missing is 1
     */
    public function __construct(
        private readonly array $enemyForcesByNpcId,
        private readonly array $aoeFactorByNpcId,
        private readonly int   $minRunsKilled,
        private readonly int   $minRunsSeenForDeaths,
    ) {
    }

    /**
     * @param  Collection<int, NpcWorthMetric> $metrics Every metric of one dungeon, any brackets
     * @return Collection<int, NpcWorthScore>  One per metric, in the same order
     */
    public function calculate(Collection $metrics): Collection
    {
        $medians = $metrics
            ->groupBy('key_level_min')
            ->map(fn(Collection $bracketMetrics) => [
                'effectiveHealthPerForce' => $this->median($bracketMetrics->map(fn(NpcWorthMetric $metric) => $this->getEffectiveHealthPerForce($metric))),
                'damagePerForce'          => $this->median($bracketMetrics->map(fn(NpcWorthMetric $metric) => $this->getDamagePerForce($metric))),
            ]);

        return $metrics->map(function (NpcWorthMetric $metric) use ($medians) {
            $median = $medians->get($metric->key_level_min);

            return $this->score($metric, $median['effectiveHealthPerForce'] ?? null, $median['damagePerForce'] ?? null);
        });
    }

    /**
     * The AoE factor of one placement, by the number of enemies in its pack (1 when it has no pack).
     */
    public static function getAoeFactor(int $packSize): float
    {
        return match (true) {
            $packSize <= 1  => self::AOE_FACTOR_ALONE,
            $packSize === 2 => self::AOE_FACTOR_PAIR,
            default         => self::AOE_FACTOR_PACK,
        };
    }

    private function score(NpcWorthMetric $metric, ?float $medianEffectiveHealthPerForce, ?float $medianDamagePerForce): NpcWorthScore
    {
        $effectiveHealthPerForce = $this->getEffectiveHealthPerForce($metric);
        $aoeFactor               = $this->aoeFactorByNpcId[$metric->npc_id] ?? self::AOE_FACTOR_PACK;

        $value = $effectiveHealthPerForce !== null && $medianEffectiveHealthPerForce !== null
            ? $medianEffectiveHealthPerForce / $effectiveHealthPerForce
            : null;

        $damagePerForce = $this->getDamagePerForce($metric);
        $danger         = $damagePerForce !== null && $medianDamagePerForce !== null && $medianDamagePerForce > 0
            ? $damagePerForce / $medianDamagePerForce
            : null;

        $annoyance = $metric->engaged_ms >= self::MIN_ENGAGED_MS_FOR_ANNOYANCE
            ? ($metric->casts_interrupted + $metric->dispelled + $metric->purged) / ($metric->engaged_ms / 60_000)
            : null;

        $deathsPerRun = $metric->runs_seen >= $this->minRunsSeenForDeaths && $metric->runs_seen > 0
            ? $metric->player_deaths / $metric->runs_seen
            : null;

        $score = null;
        if ($value !== null && $metric->runs_killed >= $this->minRunsKilled) {
            $log2Danger = $danger === null ? 0.0 : max(
                -self::MAX_ABS_LOG2_DANGER,
                min(self::MAX_ABS_LOG2_DANGER, log(max($danger, PHP_FLOAT_MIN), 2)),
            );

            $score = log($value * $aoeFactor, 2)
                - self::DANGER_WEIGHT * $log2Danger
                - self::ANNOYANCE_WEIGHT * ($annoyance ?? 0.0)
                - self::DEATHS_WEIGHT * ($deathsPerRun ?? 0.0);
        }

        return new NpcWorthScore(
            $metric,
            $score,
            $value,
            $effectiveHealthPerForce,
            $aoeFactor,
            $danger,
            $annoyance,
            $deathsPerRun,
        );
    }

    private function getEffectiveHealthPerForce(NpcWorthMetric $metric): ?float
    {
        $enemyForces = $this->enemyForcesByNpcId[$metric->npc_id] ?? 0;
        if ($enemyForces <= 0 || $metric->units_killed <= 0 || $metric->killed_damage_taken <= 0) {
            return null;
        }

        return $metric->killed_damage_taken / $metric->units_killed / $enemyForces;
    }

    private function getDamagePerForce(NpcWorthMetric $metric): ?float
    {
        $enemyForces = $this->enemyForcesByNpcId[$metric->npc_id] ?? 0;
        if ($enemyForces <= 0 || $metric->units_engaged <= 0) {
            return null;
        }

        return $metric->damage_done / $metric->units_engaged / $enemyForces;
    }

    /**
     * @param Collection<int, float|null> $values
     */
    private function median(Collection $values): ?float
    {
        $values = $values->filter(static fn(?float $value) => $value !== null);

        return $values->isEmpty() ? null : (float)$values->median();
    }
}
