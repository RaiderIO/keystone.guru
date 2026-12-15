<?php

namespace App\Service\Npc;

use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Season;
use App\Service\Npc\Dtos\NpcWorthScore;
use Illuminate\Support\Collection;

interface NpcWorthScoreServiceInterface
{
    /**
     * The scores of every NPC of the dungeon in its {@see getSeasonForDungeon()} season, per key level bracket with at
     * least keystoneguru.combat_log_worth_observations.metrics.min_runs runs, ordered by bracket and NPC id, each
     * metric with its season set. Enemy forces and pack sizes come from the given mapping version, or the dungeon's
     * current one.
     *
     * @return Collection<int, NpcWorthScore>
     */
    public function getScoresForDungeon(Dungeon $dungeon, ?MappingVersion $mappingVersion = null): Collection;

    /**
     * The NPC's scores in every dungeon it has metrics for, each in that dungeon's {@see getSeasonForDungeon()} season,
     * ordered by dungeon and bracket.
     *
     * @return Collection<int, NpcWorthScore>
     */
    public function getScoresForNpc(Npc $npc): Collection;

    /**
     * The dungeon's scores against the mapping version in the compact form the enemy map tooltip reads, keyed by NPC
     * id, cached for an hour. Empty when building them fails: the scores are a hint no map page may break on.
     *
     * @return array<int, list<array<string, int|float|null>>>
     */
    public function getMapContextScores(Dungeon $dungeon, MappingVersion $mappingVersion): array;

    /**
     * The season whose metrics the scores of the dungeon read: the one ingestion files its runs' affix groups under -
     * its upcoming season when that overlaps the current one, else its most recent season, else the current season of
     * its expansion. Null when none applies; the dungeon then has no scores.
     */
    public function getSeasonForDungeon(Dungeon $dungeon): ?Season;

    /**
     * Drops the cached map context scores of every mapping version of the dungeon.
     */
    public function forgetMapContextScores(int $dungeonId): void;
}
