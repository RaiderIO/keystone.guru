<?php

namespace App\Logic\NpcWorth;

use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Models\CombatLog\CombatLogPullObservation;

/**
 * Sums the worth observations of one dungeon into one npc_worth_metrics row per NPC id and key level bracket.
 *
 * A Raider.IO run arrives as run_<id>_segment_<n> files that each hold a part of the run and share its run_key; their
 * rows are added up as one run. A full_run_<id> file holds the whole run, so when one exists it replaces the run's
 * segments, and the same segment file ingested from two directories is used once. Any other file has a run key of
 * its own path, so it is told apart by path and run index alone. Call {@see setRunFiles()} before adding
 * observations: rows of a file it did not list are ignored.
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

    /** @var array<string, array<string, true>> combat log path => run identities, for the files and runs whose rows are used */
    private array $acceptedPaths = [];

    /** @var array<string, int> run identity => bracket min, for the runs in a bracket */
    private array $runBrackets = [];

    /** @var array<int, array<int, array{seen: array<string, true>, killed: array<string, true>}>> bracket => npc id => run identities */
    private array $runsByNpc = [];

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

    /**
     * Decides which files' rows count, and the key level of each run: the highest any of its files recorded, since a
     * later segment may lack the CHALLENGE_MODE_START that carries it.
     *
     * @param iterable<array{run_key: string, combat_log_path: string, run_index: int, key_level: int|null}> $runFiles one entry per file and run index
     */
    public function setRunFiles(iterable $runFiles): void
    {
        /** @var array<string, array<string, array<string, string>>> $pathsByIdentity run identity => full|segment => file name => path */
        $pathsByIdentity = [];
        $keyLevels       = [];
        foreach ($runFiles as $runFile) {
            $identity = self::getRunIdentity($runFile['run_key'], $runFile['run_index']);
            $fileName = basename($runFile['combat_log_path']);
            $kind     = str_starts_with($fileName, 'full_run_') ? 'full' : 'segment';

            $pathsByIdentity[$identity][$kind][$fileName] ??= $runFile['combat_log_path'];
            if ($runFile['key_level'] !== null) {
                $keyLevels[$identity] = max($keyLevels[$identity] ?? 0, $runFile['key_level']);
            }
        }

        foreach ($pathsByIdentity as $identity => $pathsByKind) {
            $bracketMin = $this->getBracketMin($keyLevels[$identity] ?? null);
            if ($bracketMin === null) {
                continue;
            }

            $paths = isset($pathsByKind['full']) ? array_slice($pathsByKind['full'], 0, 1) : $pathsByKind['segment'];
            foreach ($paths as $path) {
                $this->acceptedPaths[$path][$identity] = true;
            }

            $this->runBrackets[$identity]                = $bracketMin;
            $this->runsByBracket[$bracketMin][$identity] = true;
        }
    }

    public function addNpcObservation(CombatLogNpcWorthObservation $observation): void
    {
        $identity = $this->getAcceptedRunIdentity($observation->run_key, $observation->run_index, $observation->combat_log_path);
        if ($identity === null) {
            return;
        }

        $bracketMin = $this->runBrackets[$identity];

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
            $this->runsByNpc[$bracketMin][$observation->npc_id]['seen'][$identity] = true;
        }

        if ($observation->units_killed > 0) {
            $this->runsByNpc[$bracketMin][$observation->npc_id]['killed'][$identity] = true;
        }
    }

    /**
     * @param array<int, true> $bossNpcIds the NPC ids to count attempts and kills of
     */
    public function addPullObservation(CombatLogPullObservation $observation, array $bossNpcIds): void
    {
        $identity = $this->getAcceptedRunIdentity($observation->run_key, $observation->run_index, $observation->combat_log_path);
        if ($identity === null) {
            return;
        }

        $bracketMin = $this->runBrackets[$identity];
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
        return count($this->runBrackets);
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
                    'runs_seen'     => count($this->runsByNpc[$bracketMin][$npcId]['seen'] ?? []),
                    'runs_killed'   => count($this->runsByNpc[$bracketMin][$npcId]['killed'] ?? []),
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
     * The identity of the run the file's rows belong to, or null when they are not to be counted.
     */
    private function getAcceptedRunIdentity(string $runKey, int $runIndex, string $combatLogPath): ?string
    {
        $identity = self::getRunIdentity($runKey, $runIndex);

        return isset($this->acceptedPaths[$combatLogPath][$identity]) ? $identity : null;
    }

    /**
     * @return array<string, int>
     */
    private function &getSums(int $bracketMin, int $npcId): array
    {
        if (!isset($this->sums[$bracketMin][$npcId])) {
            $this->sums[$bracketMin][$npcId] = array_fill_keys(
                array_merge(self::OBSERVATION_FIELDS, self::SPELL_FIELDS, ['boss_attempts', 'boss_kills']),
                0,
            );
        }

        return $this->sums[$bracketMin][$npcId];
    }

    /**
     * The segments of a Raider.IO run each start their run index at 0, so a run:<id> key is the run on its own; any
     * other file can hold several runs, told apart by their index.
     */
    private static function getRunIdentity(string $runKey, int $runIndex): string
    {
        return str_starts_with($runKey, 'run:') ? $runKey : sprintf('%s#%d', $runKey, $runIndex);
    }
}
