<?php

namespace App\Service\Team\Dtos;

/**
 * What became of the assigned routes of one lineup when they were copied to another one.
 */
readonly class TeamAssignedRouteCopyResult
{
    public function __construct(
        public int $copiedCount = 0,
        public int $leftOutCount = 0,
    ) {
    }
}
