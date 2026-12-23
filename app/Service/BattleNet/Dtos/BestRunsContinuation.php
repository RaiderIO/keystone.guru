<?php

namespace App\Service\BattleNet\Dtos;

/** Where the next batch of a refresh starts, and when. */
readonly class BestRunsContinuation
{
    /**
     * @param int $afterCharacterId UserCharacter::$id of the last character that is done
     * @param int $pauses           How many times in a row the refresh had to wait for Blizzard
     */
    public function __construct(
        public int $afterCharacterId,
        public int $delaySeconds = 0,
        public int $pauses = 0,
    ) {
    }
}
