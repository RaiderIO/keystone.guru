<?php

namespace App\Service\Team\Dtos;

use App\Models\Team\TeamLineup;

/**
 * A new lineup that started with the assigned routes of another one.
 */
readonly class TeamLineupWithCopiedRoutes
{
    public function __construct(
        public TeamLineup                  $lineup,
        public TeamAssignedRouteCopyResult $copyResult,
    ) {
    }
}
