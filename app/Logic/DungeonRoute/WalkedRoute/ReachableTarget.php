<?php

namespace App\Logic\DungeonRoute\WalkedRoute;

readonly class ReachableTarget
{
    public function __construct(
        /** The walk there, around whatever still stands, in yards. */
        public float $distance,
        /** False when nothing is known about what stands in the way, e.g. on a floor without a walk graph. */
        public bool  $verified,
    ) {
    }
}
