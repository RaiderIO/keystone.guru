<?php

namespace App\Service\Npc;

use App\Models\Dungeon;
use App\Service\Npc\Dtos\NpcWorthMetricBuildResult;
use Illuminate\Support\Collection;

interface NpcWorthMetricServiceInterface
{
    /**
     * Rebuilds the metrics of every dungeon with worth observations, or of the given dungeon only.
     *
     * @return Collection<int, NpcWorthMetricBuildResult>
     */
    public function buildAll(?Dungeon $dungeon = null): Collection;

    /**
     * Replaces the dungeon's npc_worth_metrics rows with the sums of its worth observations, one row per NPC id and
     * key level bracket. A dungeon without observations in any bracket keeps its rows.
     */
    public function buildDungeon(int $dungeonId): NpcWorthMetricBuildResult;
}
