<?php

namespace App\Http\Controllers\Traits;

use App\Exceptions\DungeonRoute\DungeonRouteLimitReachedException;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteLimitType;

/**
 * Caps on how many objects of a given type a single dungeon route may hold. Hitting a configured cap is not "you are
 * not allowed" - it is a request the server understood and refuses to process, i.e. a 422.
 */
trait EnforcesDungeonRouteLimits
{
    /**
     * @throws DungeonRouteLimitReachedException When the route already holds the configured maximum of the given type
     */
    protected function abortIfDungeonRouteLimitReached(DungeonRoute $dungeonRoute, DungeonRouteLimitType $type): void
    {
        if ($type->isReachedFor($dungeonRoute)) {
            throw new DungeonRouteLimitReachedException($type);
        }
    }
}
