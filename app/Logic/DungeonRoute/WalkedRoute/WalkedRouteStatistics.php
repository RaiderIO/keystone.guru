<?php

namespace App\Logic\DungeonRoute\WalkedRoute;

readonly class WalkedRouteStatistics
{
    public function __construct(
        /** From the start through every pull in order, floor switches included, in yards. */
        public float $walkedDistance,
        /** From the start through the bosses in route order, in yards. */
        public float $backboneDistance,
        /** Pulls of a group that could not be walked to without walking into something else that still stood. */
        public int   $aggroViolations,
        /** Floor switches taken on the walk from the start through every pull. */
        public int   $floorSwitches,
    ) {
    }

    public function getWalkedToBackboneRatio(): ?float
    {
        return $this->backboneDistance > 0 ? $this->walkedDistance / $this->backboneDistance : null;
    }
}
