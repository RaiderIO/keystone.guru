<?php

namespace App\Service\CombatLog\Dtos;

interface CombatLogRunContextInterface
{
    public function getKeyLevel(): int;

    /**
     * @return int[]
     */
    public function getAffixIds(): array;

    /**
     * The id of the season the run was played in, when the source of the log knows it.
     */
    public function getSeasonId(): ?int;
}
