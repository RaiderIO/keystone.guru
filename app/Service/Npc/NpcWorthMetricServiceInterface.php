<?php

namespace App\Service\Npc;

use App\Models\Dungeon;
use App\Service\Npc\Dtos\NpcWorthMetricBuildResult;
use Illuminate\Support\Collection;

interface NpcWorthMetricServiceInterface
{
    /**
     * Rebuilds the metrics of every dungeon with worth observations and deletes those of every other dungeon, or rebuilds
     * the given dungeon only.
     *
     * @return Collection<int, NpcWorthMetricBuildResult>
     */
    public function buildAll(?Dungeon $dungeon = null): Collection;

    /**
     * Replaces the dungeon's npc_worth_metrics rows with the sums of its worth observations, one row per season, NPC id
     * and key level bracket of that season. A run whose season cannot be told is left out. A dungeon without
     * observations in any bracket ends up with no rows.
     */
    public function buildDungeon(int $dungeonId): NpcWorthMetricBuildResult;
}
