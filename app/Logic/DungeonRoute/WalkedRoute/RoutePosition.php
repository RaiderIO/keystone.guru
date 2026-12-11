<?php

namespace App\Logic\DungeonRoute\WalkedRoute;

/**
 * A point a party can stand on, in in-game yards on its floor.
 */
readonly class RoutePosition
{
    public function __construct(
        /** Identifies the point to the world that handed it out, e.g. `group:12` or `start:3`. */
        public string $key,
        public int    $floorId,
        public float  $x,
        public float  $y,
    ) {
    }
}
