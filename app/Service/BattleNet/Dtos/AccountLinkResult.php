<?php

namespace App\Service\BattleNet\Dtos;

readonly class AccountLinkResult
{
    /**
     * @param int          $characterCount The number of characters stored
     * @param list<string> $failedRegions  GameServerRegion::* that could not be read
     * @param bool         $isIncomplete   Whether some characters could not be read
     */
    public function __construct(
        public AccountLinkOutcome $outcome,
        public int                $characterCount = 0,
        public array              $failedRegions = [],
        public bool               $isIncomplete = false,
    ) {
    }
}
