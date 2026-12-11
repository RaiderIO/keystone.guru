<?php

namespace App\Service\DungeonRoute\Dtos;

use App\Logic\DungeonRoute\WalkedRoute\WalkedRoutePlan;
use App\Models\DungeonRoute\DungeonRoute;

readonly class GeneratedTestRoute
{
    public function __construct(
        public DungeonRoute    $dungeonRoute,
        public WalkedRoutePlan $plan,
        /** Generating with this seed and a count of 1 plans the same route again. */
        public int             $seed,
        public int             $keyLevel,
    ) {
    }
}
