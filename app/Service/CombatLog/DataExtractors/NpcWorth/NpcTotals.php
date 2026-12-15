<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

/**
 * What one NPC id's units did in a run, apart from what is summed from the units themselves.
 */
final class NpcTotals
{
    public int $seen = 0;

    public int $summoned = 0;

    /** Damage the NPC's units dealt to players while engaged */
    public int $damageDone = 0;

    /** Player deaths to an overkilling hit from one of the NPC's units */
    public int $playerDeaths = 0;

    /** @var array<int, SpellCounts> spell id => counts */
    public array $spells = [];

    public function __construct(
        public readonly int    $dungeonId,
        public readonly ?int   $keyLevel,
        /** @var list<int>|null */
        public readonly ?array $affixIds,
    ) {
    }

    public function spellCounts(int $spellId): SpellCounts
    {
        return $this->spells[$spellId] ??= new SpellCounts();
    }
}
