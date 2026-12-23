<?php

namespace App\Service\RaiderIO\Dtos;

use Illuminate\Support\Carbon;

/**
 * A Mythic+ run that a character completed within the time limit.
 */
readonly class CharacterTimedRun
{
    /**
     * @param int $challengeModeId As Dungeon::$challenge_mode_id
     */
    public function __construct(
        public int    $challengeModeId,
        public int    $keyLevel,
        public Carbon $completedAt,
    ) {
    }
}
