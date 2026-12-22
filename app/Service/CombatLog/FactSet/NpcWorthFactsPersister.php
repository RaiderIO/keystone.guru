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
                'dungeon_id'          => $row->dungeonId,
                'npc_id'              => $row->npcId,
                'run_index'           => $row->runIndex,
                'key_level'           => $row->keyLevel,
                'affix_group_id'      => $resolveAffixGroupId($row->dungeonId, $row->affixIds),
                'run_at'              => $runAtByRunIndex[$row->runIndex] ?? null,
                'units_seen'          => $row->unitsSeen,
                'units_summoned'      => $row->unitsSummoned,
                'units_engaged'       => $row->unitsEngaged,
                'units_killed'        => $row->unitsKilled,
                'max_hp'              => $row->maxHp,
                'killed_max_hp'       => $row->killedMaxHp,
                'engaged_ms'          => $row->engagedMs,
                'damage_taken'        => $row->damageTaken,
                'killed_damage_taken' => $row->killedDamageTaken,
                'damage_done'         => $row->damageDone,
                'player_deaths'       => $row->playerDeaths,
                'spells'              => json_encode((object)$row->spells, JSON_THROW_ON_ERROR),
            ] + $fileRow;
        }

        foreach ($facts->pullRows as $row) {
            $pullRows[] = [
                'dungeon_id'     => $row->dungeonId,
                'run_index'      => $row->runIndex,
                'pull_index'     => $row->pullIndex,
                'key_level'      => $row->keyLevel,
                'affix_group_id' => $resolveAffixGroupId($row->dungeonId, $row->affixIds),
                'run_at'         => $runAtByRunIndex[$row->runIndex] ?? null,
                'encounter_id'   => $row->encounterId,
                'duration_ms'    => $row->durationMs,
                'npcs'           => json_encode((object)$row->npcs, JSON_THROW_ON_ERROR),
                'killed_max_hp'  => $row->killedMaxHp,
                'player_deaths'  => $row->playerDeaths,
                'party_spec_ids' => json_encode($row->partySpecIds, JSON_THROW_ON_ERROR),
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
