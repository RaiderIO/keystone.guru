<?php

namespace App\Logic\NpcWorth;

use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Models\CombatLog\CombatLogPullObservation;

/**
 * Sums the worth observations of one dungeon into one npc_worth_metrics row per NPC id and key level bracket. A run is
 * counted once: when the same run was ingested from more than one file, only the rows of the first file are used.
 */
class NpcWorthMetricAggregator
{
    private const array SPELL_FIELDS = [
        'casts_started',
        'casts_interrupted',
        'casts_completed',
        'debuffs_applied',
        'dispelled',
        'purged',
        'healing',
    ];

    private const array OBSERVATION_FIELDS = [
        'units_seen',
        'units_summoned',
        'units_engaged',
        'units_killed',
        'killed_max_hp',
        'killed_damage_taken',
        'engaged_ms',
        'damage_done',
        'player_deaths',
    ];

    /** @var array<string, string> run identity => the combat log path its rows are taken from */
    private array $runPaths = [];

    /** @var array<int, array<string, true>> bracket => run identities */
    private array $runsByBracket = [];

    /** @var array<int, array<int, array<string, int>>> bracket => npc id => summed fields */
    private array $sums = [];

    /**
     * @param list<int> $bracketMins the lowest key level of every bracket, ascending
     */
    public function __construct(private readonly array $bracketMins)
    {
    }

    public static function fromConfig(): self
    {
        $bracketMins = array_map(intval(...), config('keystoneguru.combat_log_worth_observations.metrics.key_level_brackets'));
        sort($bracketMins);

        return new self(array_values(array_unique($bracketMins)));
    }

    /**
     * The lowest key level of the bracket the key level falls in, or null when it falls in none.
     */
    public function getBracketMin(?int $keyLevel): ?int
    {
        if ($keyLevel === null) {
            return null;
        }

        $result = null;
        foreach ($this->bracketMins as $bracketMin) {
            if ($keyLevel >= $bracketMin) {
                $result = $bracketMin;
            }
        }

        return $result;
    }

    /**
     * The highest key level of the bracket starting at $bracketMin, or null for the open-ended last bracket.
     */
    public function getBracketMax(int $bracketMin): ?int
    {
        foreach ($this->bracketMins as $candidate) {
            if ($candidate > $bracketMin) {
                return $candidate - 1;
            }
        }

        return null;
    }

    public function addNpcObservation(CombatLogNpcWorthObservation $observation): void
    {
        $bracketMin = $this->acceptRun($observation->run_key, $observation->run_index, $observation->combat_log_path, $observation->key_level);
        if ($bracketMin === null) {
            return;
        }

        $sums = &$this->getSums($bracketMin, $observation->npc_id);
        foreach (self::OBSERVATION_FIELDS as $field) {
            $sums[$field] += (int)$observation->{$field};
        }

        foreach ($observation->spells as $spellCounts) {
            foreach (self::SPELL_FIELDS as $field) {
                $sums[$field] += $spellCounts[$field];
            }
        }

        if ($observation->units_seen > 0) {
            $sums['runs_seen']++;
        }

        if ($observation->units_killed > 0) {
            $sums['runs_killed']++;
        }
    }

    /**
     * @param array<int, true> $bossNpcIds the NPC ids to count attempts and kills of
     */
    public function addPullObservation(CombatLogPullObservation $observation, array $bossNpcIds): void
    {
        $bracketMin = $this->acceptRun($observation->run_key, $observation->run_index, $observation->combat_log_path, $observation->key_level);
        if ($bracketMin === null) {
            return;
        }

        foreach ($observation->npcs as $npcId => $counts) {
            $npcId = (int)$npcId;
            if (!isset($bossNpcIds[$npcId]) || $counts['engaged'] === 0) {
                continue;
            }

            $sums = &$this->getSums($bracketMin, $npcId);
            $sums['boss_attempts']++;
            if ($counts['killed'] > 0) {
                $sums['boss_kills']++;
            }
        }
    }

    public function getRunCount(): int
    {
        return count($this->runPaths);
    }

    /**
     * @return list<int>
     */
    public function getNpcIds(): array
    {
        $npcIds = [];
        foreach ($this->sums as $sumsByNpcId) {
            foreach (array_keys($sumsByNpcId) as $npcId) {
                $npcIds[$npcId] = $npcId;
            }
        }

        return array_values($npcIds);
    }

    /**
     * @param  array<int, true>              $bossNpcIds bosses get attempts and kills, even when none were seen
     * @return list<array<string, int|null>>
     */
    public function getRows(array $bossNpcIds): array
    {
        $rows = [];
        ksort($this->sums);
        foreach ($this->sums as $bracketMin => $sumsByNpcId) {
            ksort($sumsByNpcId);
            foreach ($sumsByNpcId as $npcId => $sums) {
                $isBoss = isset($bossNpcIds[$npcId]);

                $rows[] = array_merge($sums, [
                    'npc_id'        => $npcId,
                    'key_level_min' => $bracketMin,
                    'key_level_max' => $this->getBracketMax($bracketMin),
                    'run_count'     => count($this->runsByBracket[$bracketMin] ?? []),
                    'boss_attempts' => $isBoss ? $sums['boss_attempts'] : null,
                    'boss_kills'    => $isBoss ? $sums['boss_kills'] : null,
                ]);
            }
        }

        return $rows;
    }

    /**
     * Registers the run and returns its bracket, or null when its rows are not to be counted.
     */
    private function acceptRun(string $runKey, int $runIndex, string $combatLogPath, ?int $keyLevel): ?int
    {
        $bracketMin = $this->getBracketMin($keyLevel);
        if ($bracketMin === null) {
            return null;
        }

        $runIdentity = sprintf('%s#%d', $runKey, $runIndex);
        $runPath     = $this->runPaths[$runIdentity] ??= $combatLogPath;
        if ($runPath !== $combatLogPath) {
            return null;
        }

        $this->runsByBracket[$bracketMin][$runIdentity] = true;

        return $bracketMin;
    }

    /**
     * @return array<string, int>
     */
    private function &getSums(int $bracketMin, int $npcId): array
    {
        if (!isset($this->sums[$bracketMin][$npcId])) {
            $this->sums[$bracketMin][$npcId] = array_fill_keys(
                array_merge(['runs_seen', 'runs_killed'], self::OBSERVATION_FIELDS, self::SPELL_FIELDS, ['boss_attempts', 'boss_kills']),
                0,
            );
        }

        return $this->sums[$bracketMin][$npcId];
    }
}
