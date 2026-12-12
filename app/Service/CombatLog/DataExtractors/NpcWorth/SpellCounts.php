<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

use JsonSerializable;

/**
 * What one NPC id did with one spell in a run.
 */
final class SpellCounts implements JsonSerializable
{
    public int $castsStarted = 0;

    public int $castsInterrupted = 0;

    public int $castsCompleted = 0;

    /** Debuffs the spell applied to players */
    public int $debuffsApplied = 0;

    /** Player-side dispels of the spell's debuff off a player-side unit */
    public int $dispelled = 0;

    /** Player-side dispels, soothes or spellsteals of the spell's buff off the NPC */
    public int $purged = 0;

    /** Effective healing on another NPC unit */
    public int $healing = 0;

    /**
     * @return array<string, int> the shape of an entry in combat_log_npc_worth_observations.spells
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return [
            'casts_started'     => $this->castsStarted,
            'casts_interrupted' => $this->castsInterrupted,
            'casts_completed'   => $this->castsCompleted,
            'debuffs_applied'   => $this->debuffsApplied,
            'dispelled'         => $this->dispelled,
            'purged'            => $this->purged,
            'healing'           => $this->healing,
        ];
    }
}
