<?php

namespace App\Service\Team\Dtos;

use App\Models\Team\TeamAgreedRoute;

readonly class TeamAgreedRouteContinuationResult
{
    /**
     * @param TeamAgreedRoute          $agreedRoute The agreement on the copy
     * @param TeamAgreedRouteLoss|null $loss        Only for a copy that was published by this
     */
    public function __construct(
        public TeamAgreedRoute      $agreedRoute,
        public ?TeamAgreedRouteLoss $loss = null,
    ) {
    }
}
