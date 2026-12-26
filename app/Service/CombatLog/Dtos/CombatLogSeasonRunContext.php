<?php

namespace App\Service\CombatLog\Dtos;

/**
 * A run context together with the season the run was played in.
 */
readonly class CombatLogSeasonRunContext implements CombatLogRunContextInterface
{
    public function __construct(
        private CombatLogRunContextInterface $runContext,
        private ?int                         $seasonId,
    ) {
    }

    public function getKeyLevel(): int
    {
        return $this->runContext->getKeyLevel();
    }

    /**
     * @return int[]
     */
    public function getAffixIds(): array
    {
        return $this->runContext->getAffixIds();
    }

    public function getSeasonId(): ?int
    {
        return $this->seasonId;
    }
}
