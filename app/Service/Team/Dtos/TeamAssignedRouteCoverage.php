<?php

namespace App\Service\Team\Dtos;

use App\Logic\Structs\KeyLevelRange;
use App\Models\Team\TeamAssignedRoute;

/**
 * The key levels an assigned route answers for. For a team default seen from a lineup that is less than its own range
 * wherever the lineup has a route of its own.
 */
readonly class TeamAssignedRouteCoverage
{
    public function __construct(
        public KeyLevelRange     $levels,
        public TeamAssignedRoute $assignedRoute,
    ) {
    }

    /**
     * Whether this is the team's default rather than the lineup's own route.
     */
    public function isTeamDefault(): bool
    {
        return $this->assignedRoute->isTeamDefault();
    }
}
