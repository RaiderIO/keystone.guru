<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

/**
 * The dungeon a run of lines takes place in. A new instance is a new context, even with the same values: that is how
 * the extraction tells a ZONE_CHANGE or a new CHALLENGE_MODE_START apart from the lines after it.
 */
final readonly class NpcWorthContext
{
    /**
     * @param list<int>|null $affixIds as the log or the run context gave them; the affix group is resolved on persist
     */
    public function __construct(
        public int    $dungeonId,
        public ?int   $keyLevel = null,
        public ?array $affixIds = null,
    ) {
    }
}
