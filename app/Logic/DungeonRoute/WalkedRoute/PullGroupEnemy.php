<?php

namespace App\Logic\DungeonRoute\WalkedRoute;

readonly class PullGroupEnemy
{
    public function __construct(
        public int     $id,
        /** Enemies sharing a key count their forces once per route; null when the enemy gives none. */
        public ?string $forcesKey,
        /** The forces its key adds to a route. */
        public int     $forces,
        /** Any consistent scale works: the planner only compares groups by the ratio of their health. */
        public float   $health,
        public bool    $isBoss = false,
        public bool    $isFinalBoss = false,
    ) {
    }
}
