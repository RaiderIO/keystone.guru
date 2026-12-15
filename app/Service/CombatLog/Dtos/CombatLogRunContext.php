<?php

namespace App\Service\CombatLog\Dtos;

readonly class CombatLogRunContext implements CombatLogRunContextInterface
{
    /**
     * @param int[] $affixIds
     */
    public function __construct(
        public int   $keyLevel,
        public array $affixIds,
        public ?int  $seasonId = null,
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
        // Jobs queued before the property existed unserialize without it
        return $this->seasonId ?? null;
    }
}
