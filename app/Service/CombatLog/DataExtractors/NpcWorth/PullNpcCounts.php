<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

use JsonSerializable;

/**
 * How many units of one NPC id a pull engaged and killed.
 */
final class PullNpcCounts implements JsonSerializable
{
    public int $engaged = 0;

    public int $killed = 0;

    /**
     * @return array{engaged: int, killed: int} the shape of an entry in combat_log_pull_observations.npcs
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return [
            'engaged' => $this->engaged,
            'killed'  => $this->killed,
        ];
    }
}
