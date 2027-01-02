<?php

namespace App\Service\CombatLog\Dtos;

/**
 * Serialized into queued jobs, and a readonly class refuses to unserialize a property it does not declare: a property
 * added here makes the jobs of a new release crash on a worker that still runs the previous one.
 */
readonly class CombatLogRunContext implements CombatLogRunContextInterface
{
    /**
     * @param int[] $affixIds
     */
    public function __construct(
        public int   $keyLevel,
        public array $affixIds,
    ) {
    }

    public function getKeyLevel(): int
    {
        return $this->keyLevel;
    }

    /**
     * @return int[]
     */
    public function getAffixIds(): array
    {
        return $this->affixIds;
    }

    public function getSeasonId(): ?int
    {
        return null;
    }
}
