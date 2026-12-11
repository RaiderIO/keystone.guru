<?php

namespace App\Logic\DungeonRoute\WalkedRoute;

readonly class RouteFloorSwitch
{
    public function __construct(
        /** Where the switch is taken, on the floor being left. */
        public RoutePosition $departure,
        /** Where the party arrives on the next floor. */
        public RoutePosition $arrival,
    ) {
    }
}
