<?php

namespace App\Logic\Spell\DuplicateSpells;

use App\Models\Spell\Spell;

/**
 * A spell hidden as a duplicate, with the NPCs that show no spell of its name.
 */
readonly class MissingSpell
{
    /**
     * @param array<int, int> $npcIds
     */
    public function __construct(
        public Spell $spell,
        public array $npcIds,
    ) {
    }
}
