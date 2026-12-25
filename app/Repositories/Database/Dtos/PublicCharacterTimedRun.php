<?php

namespace App\Repositories\Database\Dtos;

/**
 * The highest key a user timed in one dungeon and season with the character they show publicly, and where to check it.
 */
readonly class PublicCharacterTimedRun
{
    public function __construct(
        public int    $keyLevel,
        public string $raiderIOProfileUrl,
    ) {
    }
}
