<?php

namespace App\Service\CombatLog\FactSet;

use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcWorthObservationRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogPullObservationRepositoryInterface;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFacts;
use App\Service\CombatLog\DataExtractors\WalkGraphDataExtractor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use JsonException;

/**
 * Writes the NpcWorth facts of one combat log file to combat_log_npc_worth_observations and
 * combat_log_pull_observations, under the file's run key.
 */
class NpcWorthFactsPersister
{
    private const int INSERT_CHUNK_SIZE = 500;

    public function __construct(
        private readonly CombatLogNpcWorthObservationRepositoryInterface $combatLogNpcWorthObservationRepository,
        private readonly CombatLogPullObservationRepositoryInterface     $combatLogPullObservationRepository,
    ) {
    }

    /**
     * @param callable(int, list<int>|null): ?int $resolveAffixGroupId dungeon id and affix ids => affix group id
     * @param int|null                            $seasonId            the season the run was played in, when known
     * @param array<int, Carbon|null>             $runAtByRunIndex     run index => when the log says that run was played
     *
     * @throws JsonException
     */
    public function persist(NpcWorthFacts $facts, string $combatLogFilePath, callable $resolveAffixGroupId, ?int $seasonId = null, array $runAtByRunIndex = []): void
    {
        $now      = Carbon::now();
        $runKey   = WalkGraphDataExtractor::getRunKey($combatLogFilePath);
        $fileRow  = ['run_key' => $runKey, 'combat_log_path' => $combatLogFilePath, 'season_id' => $seasonId, 'created_at' => $now, 'updated_at' => $now];
        $npcRows  = [];
        $pullRows = [];

        foreach ($facts->npcRows as $row) {
            $npcRows[] = [
                'dungeon_id'          => $row['dungeon_id'],
                'npc_id'              => $row['npc_id'],
                'run_index'           => $row['run_index'],
                'key_level'           => $row['key_level'],
                'affix_group_id'      => $resolveAffixGroupId($row['dungeon_id'], $row['affix_ids']),
                'run_at'              => $runAtByRunIndex[$row['run_index']] ?? null,
                'units_seen'          => $row['units_seen'],
                'units_summoned'      => $row['units_summoned'],
                'units_engaged'       => $row['units_engaged'],
                'units_killed'        => $row['units_killed'],
                'max_hp'              => $row['max_hp'],
                'killed_max_hp'       => $row['killed_max_hp'],
                'engaged_ms'          => $row['engaged_ms'],
                'damage_taken'        => $row['damage_taken'],
                'killed_damage_taken' => $row['killed_damage_taken'],
                'damage_done'         => $row['damage_done'],
                'player_deaths'       => $row['player_deaths'],
                'spells'              => json_encode((object)$row['spells'], JSON_THROW_ON_ERROR),
            ] + $fileRow;
        }

        foreach ($facts->pullRows as $row) {
            $pullRows[] = [
                'dungeon_id'     => $row['dungeon_id'],
                'run_index'      => $row['run_index'],
                'pull_index'     => $row['pull_index'],
                'key_level'      => $row['key_level'],
                'affix_group_id' => $resolveAffixGroupId($row['dungeon_id'], $row['affix_ids']),
                'run_at'         => $runAtByRunIndex[$row['run_index']] ?? null,
                'encounter_id'   => $row['encounter_id'],
                'duration_ms'    => $row['duration_ms'],
                'npcs'           => json_encode((object)$row['npcs'], JSON_THROW_ON_ERROR),
                'killed_max_hp'  => $row['killed_max_hp'],
                'player_deaths'  => $row['player_deaths'],
                'party_spec_ids' => json_encode($row['party_spec_ids'], JSON_THROW_ON_ERROR),
            ] + $fileRow;
        }

        // The file's ParsedCombatLog marker is written after this, so a failure further on re-reads the whole file:
        // the unique keys skip what an earlier attempt stored, and the transaction keeps both tables in step
        DB::connection((new CombatLogNpcWorthObservation())->getConnectionName())->transaction(function () use ($npcRows, $pullRows): void {
            foreach (array_chunk($npcRows, self::INSERT_CHUNK_SIZE) as $chunk) {
                $this->combatLogNpcWorthObservationRepository->insertOrIgnore($chunk);
            }

            foreach (array_chunk($pullRows, self::INSERT_CHUNK_SIZE) as $chunk) {
                $this->combatLogPullObservationRepository->insertOrIgnore($chunk);
            }
        });
    }
}
