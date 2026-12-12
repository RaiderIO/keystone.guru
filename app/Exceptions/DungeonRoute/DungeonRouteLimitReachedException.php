<?php

namespace App\Exceptions\DungeonRoute;

use App\Models\DungeonRoute\DungeonRouteLimitType;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The route already holds the configured maximum of a capped object type. Hitting a cap is not an authorization
 * failure but a request that cannot be processed, so it renders as a 422 carrying the limit message the map editor
 * shows verbatim.
 */
class DungeonRouteLimitReachedException extends HttpException
{
    public function __construct(DungeonRouteLimitType $dungeonRouteLimitType)
    {
        parent::__construct(422, $dungeonRouteLimitType->getLimitReachedMessage());
    }
}
