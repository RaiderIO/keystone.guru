<?php

namespace App\Logic\DungeonRoute\WalkedRoute;

use Random\Randomizer;

readonly class WalkedRoutePlanOptions
{
    public function __construct(
        public int               $keyLevel,
        /** The enemy forces the route collects before the final boss, where the dungeon has them. */
        public int               $targetForces,
        /** Every random choice of the plan comes from here, so the same seed plans the same route. */
        public Randomizer        $randomizer,
        /** Null lets the randomizer pick one. */
        public ?WalkedRouteStyle $style = null,
    ) {
    }
}
