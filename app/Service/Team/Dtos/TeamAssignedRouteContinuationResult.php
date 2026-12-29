<?php

namespace App\Service\Team\Dtos;

use App\Models\Team\TeamAssignedRoute;

readonly class TeamAssignedRouteContinuationResult
{
    /**
     * @param TeamAssignedRoute          $assignedRoute The assignment of the copy
     * @param TeamAssignedRouteLoss|null $loss          Only for a copy that was published by this
     */
    public function __construct(
        public TeamAssignedRoute      $assignedRoute,
        public ?TeamAssignedRouteLoss $loss = null,
    ) {
    }
}
