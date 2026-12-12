<?php

namespace App\Logic\DungeonRoute\WalkedRoute;

readonly class WalkedRoutePlan
{
    /**
     * @param list<list<int>> $pulls the enemy ids of each pull, in route order
     */
    public function __construct(
        public RoutePosition         $start,
        public WalkedRouteStyle      $style,
        public array                 $pulls,
        /** The enemy forces the pulls add up to, each forces key counted once. */
        public int                   $forces,
        public WalkedRouteStatistics $statistics,
    ) {
    }
}
