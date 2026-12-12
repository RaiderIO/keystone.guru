<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

/**
 * One hostile or neutral NPC unit (a GUID) seen in a run.
 */
final class TrackedUnit
{
    public ?int $engagedMs = null;

    public int $lastMs = 0;

    public int $maxHp = 0;

    /** Player-side damage the unit took while engaged */
    public int $damageTaken = 0;

    public ?int $diedMs = null;

    /** Died or was defeated after it was engaged */
    public bool $killed = false;

    /** Index of the pull the unit was last engaged in */
    public ?int $pullIndex = null;

    public function __construct(
        public readonly int $npcId,
    ) {
    }

    public function isEngaged(): bool
    {
        return $this->engagedMs !== null;
    }

    public function hasDied(): bool
    {
        return $this->diedMs !== null;
    }
}
