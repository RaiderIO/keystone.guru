<?php

namespace App\Service\Team\Dtos;

use App\Models\DungeonRoute\DungeonRoute;

/**
 * What a copy for a newer season does less than the route it was made from. Enemies can be gone from the latest version of
 * the dungeon, or give fewer enemy forces.
 */
readonly class TeamAssignedRouteLoss
{
    private function __construct(
        public DungeonRoute $copy,
        public int          $originalEnemyCount,
        public int          $enemyCount,
        public int          $originalEnemyForcesPercentage,
        public int          $enemyForcesPercentage,
    ) {
    }

    /**
     * @return self|null Null when the copy kills as many enemies as the original, for the same part of the enemy forces or more
     */
    public static function between(DungeonRoute $original, DungeonRoute $copy): ?self
    {
        $loss = new self(
            $copy,
            $original->getKilledEnemyCount(),
            $copy->getKilledEnemyCount(),
            $original->getEnemyForcesPercentage(),
            $copy->getEnemyForcesPercentage(),
        );

        return $loss->enemyCount < $loss->originalEnemyCount || $loss->enemyForcesPercentage < $loss->originalEnemyForcesPercentage ? $loss : null;
    }
}
