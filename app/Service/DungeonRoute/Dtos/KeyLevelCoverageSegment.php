<?php

namespace App\Service\DungeonRoute\Dtos;

use App\Logic\Structs\KeyLevelRange;
use App\Models\DungeonRoute\DungeonRoute;

/**
 * Key levels of a dungeon that one route covers, or that no route covers.
 */
readonly class KeyLevelCoverageSegment
{
    /**
     * @param DungeonRoute|null $dungeonRoute Null for a gap
     * @param bool              $isFallback   Whether the route is there only for lack of a more specific one
     */
    public function __construct(
        public KeyLevelRange $levels,
        public ?DungeonRoute $dungeonRoute = null,
        public bool          $isFallback = false,
    ) {
    }

    /**
     * The part of this segment that is in $levels, null when there is none.
     */
    public function intersect(KeyLevelRange $levels): ?KeyLevelCoverageSegment
    {
        $intersection = $this->levels->intersect($levels);

        return $intersection === null ? null : new KeyLevelCoverageSegment($intersection, $this->dungeonRoute, $this->isFallback);
    }
}
