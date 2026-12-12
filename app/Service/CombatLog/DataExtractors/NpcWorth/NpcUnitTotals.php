<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

/**
 * The engaged units of one NPC id in a run, summed.
 */
final class NpcUnitTotals
{
    public int $engaged = 0;

    public int $killed = 0;

    public int $maxHp = 0;

    public int $killedMaxHp = 0;

    public int $engagedMs = 0;

    public int $damageTaken = 0;

    public int $killedDamageTaken = 0;

    public function add(TrackedUnit $unit): void
    {
        $this->engaged++;
        $this->maxHp += $unit->maxHp;
        $this->engagedMs += ($unit->diedMs ?? $unit->lastMs) - ($unit->engagedMs ?? $unit->lastMs);
        $this->damageTaken += $unit->damageTaken;
        if ($unit->killed) {
            $this->killed++;
            $this->killedMaxHp += $unit->maxHp;
            $this->killedDamageTaken += $unit->damageTaken;
        }
    }
}
