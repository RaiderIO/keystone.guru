<?php

namespace App\Logic\DungeonRoute\WalkedRoute;

/**
 * The shortest walk between two positions, ignoring what stands in the way.
 */
readonly class RouteWalk
{
    /**
     * @param list<RouteFloorSwitch> $floorSwitches the floor switches taken on the way, in order
     */
    public function __construct(
        public float $distance,
        public array $floorSwitches = [],
    ) {
    }
}
