<?php

namespace App\Logic\DungeonRoute\WalkedRoute;

/**
 * What a party standing somewhere can walk to without pulling anything else on the way.
 */
readonly class RouteReachability
{
    /**
     * @param array<int, ReachableTarget> $groups group id => the walk to it, for the reachable groups on the floor
     */
    public function __construct(
        public array            $groups,
        /** The walk to the goal position that was asked about; null when it is blocked or none was asked about. */
        public ?ReachableTarget $goal = null,
    ) {
    }
}
