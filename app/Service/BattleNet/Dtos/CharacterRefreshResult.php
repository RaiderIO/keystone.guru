<?php

namespace App\Service\BattleNet\Dtos;

/** What came of reading every season of one character. */
readonly class CharacterRefreshResult
{
    /**
     * @param bool                      $isUsable   Blizzard listed a timed run that we could store
     * @param bool                      $isUnusable Blizzard listed runs, or answered something else, that we could not use
     * @param CharacterRunsFailure|null $failure    Why a season got no answer, null when all of them did
     */
    public function __construct(
        public bool                  $isUsable,
        public bool                  $isUnusable,
        public ?CharacterRunsFailure $failure = null,
        public ?int                  $retryAfterSeconds = null,
    ) {
    }
}
