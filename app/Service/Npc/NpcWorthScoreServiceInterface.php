<?php

namespace App\Service\Npc;

use App\Models\Dungeon;
use App\Models\Npc\Npc;
use App\Service\Npc\Dtos\NpcWorthScore;
use Illuminate\Support\Collection;

interface NpcWorthScoreServiceInterface
{
    /**
     * The scores of every NPC of the dungeon, per key level bracket with at least
     * keystoneguru.combat_log_worth_observations.metrics.min_runs runs, ordered by bracket and NPC id.
     *
     * @return Collection<int, NpcWorthScore>
     */
    public function getScoresForDungeon(Dungeon $dungeon): Collection;

    /**
     * The NPC's scores in every dungeon it has metrics for, ordered by dungeon and bracket.
     *
     * @return Collection<int, NpcWorthScore>
     */
    public function getScoresForNpc(Npc $npc): Collection;

    /**
     * The dungeon's scores in the compact form the enemy map tooltip reads, keyed by NPC id, cached for an hour.
     *
     * @return array<int, list<array<string, int|float|null>>>
     */
    public function getMapContextScores(Dungeon $dungeon): array;
}
