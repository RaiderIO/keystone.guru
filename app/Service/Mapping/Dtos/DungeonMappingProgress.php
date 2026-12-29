<?php

namespace App\Service\Mapping\Dtos;

use App\Models\Dungeon;

/**
 * How much of one dungeon is mapped: which of its NPCs have enemy forces, and which of the enemies on its current
 * mapping version have an NPC.
 */
readonly class DungeonMappingProgress
{
    /**
     * @param int  $npcCount                   The dungeon's NPCs that are not a boss
     * @param int  $npcWithoutEnemyForcesCount Those of them whose enemy forces are unknown
     * @param int  $enemyCount                 The enemies on the current mapping version
     * @param int  $enemyWithoutNpcCount       Those of them that have no NPC assigned
     * @param bool $hasEnemyOnlyVisibleTeeming Whether any enemy only appears with the Teeming affix
     */
    public function __construct(
        public Dungeon $dungeon,
        public int     $npcCount,
        public int     $npcWithoutEnemyForcesCount,
        public int     $enemyCount,
        public int     $enemyWithoutNpcCount,
        public bool    $hasEnemyOnlyVisibleTeeming,
    ) {
    }

    public function getNpcWithEnemyForcesCount(): int
    {
        return $this->npcCount - $this->npcWithoutEnemyForcesCount;
    }

    public function getEnemyForcesPercent(): float
    {
        return $this->npcCount === 0 ? 0 : 100 - (($this->npcWithoutEnemyForcesCount / $this->npcCount) * 100);
    }

    public function getEnemyWithNpcCount(): int
    {
        return $this->enemyCount - $this->enemyWithoutNpcCount;
    }

    public function getEnemyWithNpcPercent(): float
    {
        return $this->enemyCount === 0 ? 0 : ($this->getEnemyWithNpcCount() / $this->enemyCount) * 100;
    }
}
