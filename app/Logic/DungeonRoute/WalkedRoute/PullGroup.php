<?php

namespace App\Logic\DungeonRoute\WalkedRoute;

/**
 * Enemies that are always pulled together: a pack, or an enemy that stands on its own.
 */
readonly class PullGroup
{
    /**
     * @param list<PullGroupEnemy> $enemies
     */
    public function __construct(
        public int           $id,
        /** Where the party walks to in order to pull the group. */
        public RoutePosition $position,
        public array         $enemies,
    ) {
    }

    public function isBoss(): bool
    {
        foreach ($this->enemies as $enemy) {
            if ($enemy->isBoss || $enemy->isFinalBoss) {
                return true;
            }
        }

        return false;
    }

    public function isFinalBoss(): bool
    {
        foreach ($this->enemies as $enemy) {
            if ($enemy->isFinalBoss) {
                return true;
            }
        }

        return false;
    }

    public function getHealth(): float
    {
        return array_sum(array_map(static fn(PullGroupEnemy $enemy) => $enemy->health, $this->enemies));
    }

    /**
     * @return list<int>
     */
    public function getEnemyIds(): array
    {
        return array_map(static fn(PullGroupEnemy $enemy) => $enemy->id, $this->enemies);
    }
}
