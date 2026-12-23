<?php

namespace App\Service\BattleNet\Dtos;

use Illuminate\Support\Carbon;

/** The best run of a character in one dungeon and season that was completed within the time limit. */
readonly class CharacterTimedRun
{
    /**
     * @param int $challengeModeId Blizzard's Mythic Keystone dungeon id, our Dungeon::$challenge_mode_id
     */
    public function __construct(
        public int    $challengeModeId,
        public int    $keyLevel,
        public Carbon $completedAt,
    ) {
    }
}
