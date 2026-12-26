<?php

namespace App\Service\RaiderIO\Dtos;

use Illuminate\Support\Carbon;

/**
 * A Mythic+ run that a character completed within the time limit.
 */
readonly class CharacterTimedRun
{
    /**
     * @param int  $challengeModeId     As Dungeon::$challenge_mode_id
     * @param bool $isOfRequestedSeason Whether Raider.IO listed it under the season asked for, whatever its date
     */
    public function __construct(
        public int    $challengeModeId,
        public int    $keyLevel,
        public Carbon $completedAt,
        public bool   $isOfRequestedSeason,
    ) {
    }
}
